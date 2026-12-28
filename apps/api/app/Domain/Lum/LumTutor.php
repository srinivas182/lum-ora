<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResponse;
use App\Domain\Assessment\AssessmentEngine;
use App\Domain\Billing\EntitlementService;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Content\Moderation;
use App\Domain\Curriculum\CurriculumAccess;
use App\Domain\Learners\AgeWorld;
use App\Domain\Progress\LearningDays;
use App\Domain\Speech\VoiceLanguages;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ContentItem;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Lum AI (Sprint 5C): coaching grounded in Lumora's own lessons, hint first.
 *
 * Order of checks for every message: consent → plan limit → test lock →
 * photo reading and image safety → at-risk signs (never sent to a model) →
 * moderation → retrieval → model → maths check → answer-leak check →
 * output moderation. Personal details are removed before anything leaves
 * Lumora and no learner identifiers are sent.
 */
final class LumTutor
{
    /** Fallback when a reply fails a check twice. */
    public const SAFE_FALLBACK = 'Let’s work it out together. What do you already know about this question, and what could the first step be?';

    public const SAFE_FALLBACK_ZU = 'Ake sikusebenze ndawonye. Yini osuyazi ngalo mbuzo, futhi isinyathelo sokuqala singaba yini?';

    public function __construct(
        private readonly AiGateway $ai,
        private readonly Retriever $retriever,
        private readonly MathsCheck $maths,
        private readonly Safety $safety,
        private readonly Moderation $moderation,
        private readonly AssessmentEngine $assessments,
        private readonly EntitlementService $entitlements,
        private readonly ConsentLedger $consents,
        private readonly CurriculumAccess $access,
        private readonly SafeguardingAlert $alert,
        private readonly Glossary $glossary,
    ) {}

    /** Messages left today (null = unlimited), counted from 00:00 SAST. */
    public function remainingToday(LearnerProfile $learner): ?int
    {
        $limit = $this->entitlements->limit($learner, 'lum_ai.daily_messages');

        return $limit === null ? null : max(0, $limit - $this->usedToday($learner));
    }

    public function usedToday(LearnerProfile $learner): int
    {
        $start = now(LearningDays::ZONE)->startOfDay()->utc();

        return AiMessage::query()->where('learner_profile_id', $learner->id)->where('role', 'learner')->where('created_at', '>=', $start)->count();
    }

    /** Why Lum can't help right now, or null when it can. */
    public function unavailable(LearnerProfile $learner): ?LumUnavailable
    {
        if (! $this->consents->isGranted($learner, ConsentPurpose::AiTutor)) {
            return new LumUnavailable('consent', 'Lumi needs a grown-up’s permission first. Ask your parent to switch on Lum AI in Lumora.');
        }
        if (! $learner->lum_enabled) {
            return new LumUnavailable('off', 'Lumi is switched off for now. Ask your grown-up if you need help.');
        }
        $limit = $this->entitlements->limit($learner, 'lum_ai.daily_messages');
        if ($limit === 0) {
            return new LumUnavailable('plan', 'Lum AI is part of Premium. Ask a grown-up about it.');
        }
        if ($this->assessments->inProgress($learner)) {
            return new LumUnavailable('test', 'I’ll help as soon as your test is done. You’ve got this!');
        }
        if ($limit !== null && $this->usedToday($learner) >= $limit) {
            return new LumUnavailable('limit', "That’s all {$limit} questions for today. Great asking! Lumi will be back tomorrow.");
        }
        if (! $this->ai->available()) {
            return new LumUnavailable('offline', 'Lumi is resting right now. Try again a bit later.');
        }

        return null;
    }

    /**
     * @param  array{type?: string, item?: string|null, topic?: string|null, attempts?: int, last_answer?: mixed, finished?: bool, tool?: string|null, language?: string|null, explain?: bool, response?: mixed}  $context
     * @return array{conversation: AiConversation, question: AiMessage, reply: AiMessage}
     */
    public function ask(LearnerProfile $learner, ?AiConversation $conversation, string $text, array $context = [], string $input = 'text', ?UploadedFile $image = null): array
    {
        if (($why = $this->unavailable($learner)) !== null) {
            throw $why;
        }
        [$item, $topic] = $this->resolveContext($learner, $context);
        $conversation = $this->conversation($learner, $conversation, $item, $topic);

        $imagePath = null;
        if ($image !== null) {
            $imagePath = $image->storeAs('lum/images', (string) str()->uuid().'.'.($image->extension() ?: 'jpg'), 'local') ?: null;
            $read = $this->readPhoto((string) $image->getRealPath(), (string) $image->getMimeType(), $learner->id);
            if (! $read['safe']) {
                $question = $this->store($conversation, $learner, 'learner', $text !== '' ? $text : '[photo]', $input, $imagePath);
                Storage::disk('local')->delete((string) $imagePath);
                $question->update(['image_path' => null]);
                $message = match ($read['reason']) {
                    'face' => 'I can’t look at photos of people. Please take a photo of just the question on the page.',
                    'personal_document' => 'That looks like a personal document, so I won’t read it. Please photograph only your school question.',
                    'no_question' => 'I couldn’t find a school question in that photo. Try again closer, in good light.',
                    default => 'I can’t help with that photo. Please take a photo of just your school question.',
                };

                return ['conversation' => $conversation, 'question' => $question, 'reply' => $this->store($conversation, $learner, 'lumi', $message, flags: ['photo_refused' => $read['reason']])];
            }
            $text = trim($text."\n".$read['question']);
        }

        $question = $this->store($conversation, $learner, 'learner', $text, $input, $imagePath);

        if ($this->safety->atRisk($text)) {
            $conversation->update(['flagged' => true]);
            $question->update(['flags' => ['at_risk' => true]]);
            $this->alert->send($learner);

            return ['conversation' => $conversation, 'question' => $question, 'reply' => $this->store($conversation, $learner, 'lumi', $this->safety->caringReply(), flags: ['helplines' => true])];
        }
        $in = $this->moderation->check($text);
        if (! $in['pass']) {
            $conversation->update(['flagged' => true]);
            $question->update(['flags' => ['moderation' => $in['flagged']]]);

            return ['conversation' => $conversation, 'question' => $question, 'reply' => $this->store($conversation, $learner, 'lumi', 'Let’s keep our chat kind and about your learning. What would you like help with in your lessons?', flags: ['blocked' => true])];
        }

        $tool = isset($context['tool']) && isset(LumPrompts::TOOLS[$context['tool']]) && $learner->world() === AgeWorld::Future ? $context['tool'] : null;
        // Sprint 24A: English, isiZulu, or a voice language that is live (or in testing for testers).
        $language = (string) ($context['language'] ?? 'en');
        $language = $language === 'en' || app(VoiceLanguages::class)->allowed($learner, $language) ? $language : 'en';
        // "Explain this" (6B): before answering it never solves; after, the full explanation of their own answer.
        $explain = $item !== null && (bool) ($context['explain'] ?? false) ? ((bool) ($context['finished'] ?? false) ? 'after' : 'before') : null;
        $rung = $item !== null && $tool === null ? ($explain === 'after' ? 4 : ($explain === 'before' ? 1 : $this->rung($conversation, $context))) : null;
        $passages = $this->retriever->search($learner, $text, $topic?->id, $language === 'zu' ? 'zu' : 'en');
        $subjectId = $topic?->subject_id;
        $glossary = $language !== 'en' && $subjectId !== null ? $this->glossary->terms($subjectId, $language) : collect();
        $keepEnglish = $subjectId === null || (bool) (Subject::query()->whereKey($subjectId)->value('keep_english_terms') ?? true);
        $request = $this->request($learner, $conversation, $question, $text, $item, $rung, $passages, $imagePath !== null, $tool, $language, $glossary->all(), $explain, $keepEnglish, $context['response'] ?? null);

        [$reply, $response, $flags] = $this->generate($request, $item, $rung, $language);
        if ($language !== 'en' && $response !== null && ! isset($flags['fallback'])) {
            [$reply, $flags] = $this->checkTranslation($reply, $item, $rung, $flags, $language);
            // Every subject term used in English carries its agreed isiZulu explanation.
            $missing = array_filter($this->glossary->used($reply, $glossary), fn (\stdClass $t): bool => ! str_contains(mb_strtolower($reply), mb_strtolower((string) $t->translation)));
            if ($missing !== [] && $keepEnglish) {
                $reply .= "\n\n".(['af' => 'Woorde', 'st' => 'Mantswe'][$language] ?? 'Amagama').': '.implode('; ', array_map(fn (\stdClass $t): string => "{$t->term} — {$t->translation}", $missing));
            }
        }
        $out = $this->moderation->check($reply);
        if (! $out['pass']) {
            [$reply, $flags] = [self::SAFE_FALLBACK, $flags + ['output_blocked' => $out['flagged']]];
        }

        $used = collect($response ? (array) ($this->decode($response)['sources'] ?? []) : [])->map(fn ($n): int => (int) $n - 1)
            ->map(fn (int $i) => $passages->get($i))->filter()->unique('topic_id')
            ->map(fn (object $p): array => ['topic' => $p->topic_uuid, 'title' => $p->title])->values()->all();
        if ($used === [] && $topic !== null) {
            $used = [['topic' => $topic->uuid, 'title' => $topic->title]];
        }

        $extras = array_filter([
            'choices' => $learner->world() === AgeWorld::Little && $response !== null && ! isset($flags['fallback']) ? $this->choices($this->decode($response)['choices'] ?? []) : [],
            'tool' => $tool,
            'language' => $language !== 'en' ? $language : null,
            'explain' => $explain,
            'terms' => $language !== 'en' ? array_map(fn (\stdClass $t): string => (string) $t->term, $this->glossary->used($reply, $glossary)) : [],
        ]);
        $answer = $this->store($conversation, $learner, 'lumi', $reply, rung: $rung, sources: $used, flags: $flags ?: null, response: $response, extras: $extras ?: null);

        return ['conversation' => $conversation, 'question' => $question, 'reply' => $answer];
    }

    /**
     * @return array{safe: bool, reason: string|null, question: string}
     */
    private function readPhoto(string $path, string $mime, ?int $learnerId = null): array
    {
        $data = base64_encode((string) file_get_contents($path));
        try {
            $r = $this->ai->complete(new AiRequest('tutor_photo', LumPrompts::PHOTO, [['role' => 'user', 'content' => 'Read this photo.']], [['mime' => $mime, 'data' => $data]], 800, true, $learnerId))->json();
        } catch (AiException) {
            return ['safe' => false, 'reason' => 'no_question', 'question' => ''];
        }
        $question = trim((string) ($r['question'] ?? ''));

        return ['safe' => (bool) ($r['safe'] ?? false) && $question !== '', 'reason' => $question === '' && ($r['safe'] ?? false) ? 'no_question' : ($r['reason'] ?? 'unsafe'), 'question' => mb_substr($question, 0, 2000)];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{0: ContentItem|null, 1: Topic|null}
     */
    private function resolveContext(LearnerProfile $learner, array $context): array
    {
        $item = isset($context['item']) && is_string($context['item']) ? ContentItem::query()->with('publishedVersion')->where('uuid', $context['item'])->where('status', 'published')->first() : null;
        $topic = $item !== null ? Topic::query()->find($item->topic_id) : (isset($context['topic']) && is_string($context['topic']) ? Topic::query()->where('uuid', $context['topic'])->first() : null);
        if ($topic !== null && ! $this->access->canRead($learner, $topic)) {
            return [null, null];
        }

        return [$item, $topic];
    }

    private function conversation(LearnerProfile $learner, ?AiConversation $conversation, ?ContentItem $item, ?Topic $topic): AiConversation
    {
        $ref = $item?->uuid;
        if ($conversation !== null && $conversation->learner_profile_id === $learner->id && $conversation->context_ref === $ref) {
            return $conversation;
        }

        return AiConversation::query()->create([
            'learner_profile_id' => $learner->id, 'topic_id' => $topic?->id,
            'context_type' => $item !== null ? 'item' : ($topic !== null ? 'topic' : 'free'), 'context_ref' => $ref, 'last_message_at' => now(),
        ]);
    }

    /**
     * The hint ladder: one rung per request; the full explanation only after an attempt or when the item is finished.
     *
     * @param  array<string, mixed>  $context
     */
    private function rung(AiConversation $conversation, array $context): int
    {
        if ((bool) ($context['finished'] ?? false)) {
            return 4;
        }
        $last = (int) AiMessage::query()->where('ai_conversation_id', $conversation->id)->where('role', 'lumi')->max('rung');
        $rung = min($last + 1, 4);

        return $rung === 4 && (int) ($context['attempts'] ?? 0) < 1 ? 3 : $rung;
    }

    /**
     * @param  Collection<int, object{id: int, topic_id: int, kind: string, text: string, title: string, topic_uuid: string}>  $passages
     * @param  list<\stdClass>  $glossary
     */
    private function request(LearnerProfile $learner, AiConversation $conversation, AiMessage $question, string $text, ?ContentItem $item, ?int $rung, $passages, bool $photo, ?string $tool = null, string $language = 'en', array $glossary = [], ?string $explain = null, bool $keepEnglish = true, mixed $response = null): AiRequest
    {
        $names = [$learner->first_name, $learner->display_name];
        $lessons = $passages->values()->map(fn (object $p, int $i): string => '['.($i + 1)."] ({$p->title}) {$p->text}")->implode("\n");
        $context = "Lumora lesson passages:\n".($lessons !== '' ? $lessons : '(none found)');
        if ($item !== null && $item->publishedVersion !== null) {
            $body = (array) $item->publishedVersion->body;
            $context .= "\n\nThe question on the learner’s screen: ".($body['stem'] ?? $body['problem'] ?? '')
                ."\nCorrect answer (for you only; follow the hint level): ".json_encode($body['answer'] ?? $body['correct'] ?? null)
                ."\nWorked solution (for you only): ".implode(' ', array_map('strval', array_filter((array) ($body['solution'] ?? $body['steps'] ?? []), 'is_string')));
            if ($response !== null) {
                $context .= "\nThe learner’s answer: ".mb_substr((string) json_encode($response, JSON_UNESCAPED_UNICODE), 0, 600);
            }
        }

        $history = AiMessage::query()->where('ai_conversation_id', $conversation->id)->whereKeyNot($question->id)->latest('id')->limit(6)->get()->reverse()
            ->map(fn (AiMessage $m): array => ['role' => $m->role === 'lumi' ? 'assistant' : 'user', 'content' => $this->safety->scrub($m->text, $names)])->values()->all();
        $messages = [...$history, ['role' => 'user', 'content' => $context."\n\nThe learner says: ".$this->safety->scrub($text, $names)]];

        return new AiRequest('tutor', LumPrompts::system($learner->world(), $rung, $photo, $tool, $language, $glossary, $explain, $keepEnglish), $messages, maxTokens: $learner->world() === AgeWorld::Future ? 900 : 500, json: true, learnerId: $learner->id);
    }

    /**
     * @return array{0: string, 1: AiResponse|null, 2: array<string, mixed>}
     */
    private function generate(AiRequest $request, ?ContentItem $item, ?int $rung, string $language = 'en'): array
    {
        $flags = [];
        for ($try = 0; $try < 2; $try++) {
            try {
                $response = $this->ai->complete($request);
                $reply = trim((string) ($this->decode($response)['reply'] ?? ''));
            } catch (AiException) {
                return ['Lumi can’t think right now. Try again in a minute!', null, ['ai_error' => true]];
            }
            $wrong = $this->maths->wrongClaims($reply);
            $leak = $rung !== null && $rung < 4 && $item !== null && $this->leaks($reply, $item);
            if ($reply !== '' && $wrong === [] && ! $leak) {
                return [$reply, $response, $flags];
            }
            $flags = ['retried' => true, 'maths' => $wrong, 'leak' => $leak];
            $fix = $wrong !== [] ? 'These calculations in your reply were wrong: '.implode('; ', $wrong).'. Check every step.' : 'Your reply gave away the answer. Follow the hint level and do not state the answer.';
            $request = new AiRequest($request->purpose, $request->system, [...$request->messages, ['role' => 'assistant', 'content' => $reply], ['role' => 'user', 'content' => $fix.' Write the reply again.']], $request->attachments, $request->maxTokens, true, $request->learnerId);
        }

        return [$language === 'zu' ? self::SAFE_FALLBACK_ZU : self::SAFE_FALLBACK, $response, $flags + ['fallback' => true]];
    }

    /**
     * isiZulu replies (S6-5, no human review): a second model translates the
     * reply back into English and the maths, answer-leak and moderation checks
     * run on that too, since those checks are strongest in English. A reply
     * that fails is replaced with a safe isiZulu coaching line.
     *
     * @param  array<string, mixed>  $flags
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function checkTranslation(string $reply, ?ContentItem $item, ?int $rung, array $flags, string $language = 'zu'): array
    {
        $providers = $this->ai->providers();
        $name = VoiceLanguages::name($language);
        try {
            $back = trim((string) ($this->ai->complete(new AiRequest('tutor_check', "Translate this {$name} text into English accurately, keeping numbers and maths exactly. ".'Reply with JSON: {"english": "..."}.',
                [['role' => 'user', 'content' => $reply]], maxTokens: 900, json: true, preferProvider: $providers[1] ?? null))->json()['english'] ?? ''));
        } catch (AiException) {
            return [$reply, $flags + ['back_translation' => 'unavailable']];
        }
        $wrong = $this->maths->wrongClaims($back);
        $leak = $rung !== null && $rung < 4 && $item !== null && $this->leaks($back, $item);
        $mod = $this->moderation->check($back);
        if ($wrong !== [] || $leak || ! $mod['pass']) {
            return [$language === 'zu' ? self::SAFE_FALLBACK_ZU : self::SAFE_FALLBACK, $flags + ['back_translation' => mb_substr($back, 0, 2000), 'zu_fallback' => true, 'maths' => $wrong, 'leak' => $leak]];
        }

        return [$reply, $flags + ['back_translation' => mb_substr($back, 0, 2000)]];
    }

    /**
     * Tap-to-answer choices for Sunny Clay, cleaned and checked like any reply.
     *
     * @return list<array{emoji: string, text: string}>
     */
    private function choices(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? array_slice($raw, 0, 3) : [] as $c) {
            $text = trim(mb_substr((string) (is_array($c) ? ($c['text'] ?? '') : $c), 0, 40));
            $emoji = trim(mb_substr((string) (is_array($c) ? ($c['emoji'] ?? '') : ''), 0, 4));
            if ($text !== '' && $this->moderation->check($text)['pass'] && $this->maths->wrongClaims($text) === []) {
                $out[] = ['emoji' => $emoji, 'text' => $text];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function decode(AiResponse $response): array
    {
        try {
            return $response->json();
        } catch (AiException) {
            return ['reply' => $response->text];
        }
    }

    /** True when the reply states the item's answer (and the answer isn't already in the question). */
    private function leaks(string $reply, ContentItem $item): bool
    {
        $body = (array) $item->publishedVersion?->body;
        $answer = $body['answer'] ?? null;
        if (! is_scalar($answer) || trim((string) $answer) === '') {
            return false;
        }
        $answer = trim((string) $answer);
        $stem = (string) ($body['stem'] ?? '');
        $pattern = '/(?<![\w.])'.preg_quote($answer, '/').'(?![\w]|\.\d|\/\d)/u';

        return preg_match($pattern, $reply) === 1 && preg_match($pattern, $stem) !== 1;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $sources
     * @param  array<string, mixed>|null  $flags
     * @param  array<string, mixed>|null  $extras
     */
    private function store(AiConversation $conversation, LearnerProfile $learner, string $role, string $text, string $input = 'text', ?string $imagePath = null, ?int $rung = null, ?array $sources = null, ?array $flags = null, ?AiResponse $response = null, ?array $extras = null): AiMessage
    {
        $conversation->update(['last_message_at' => now()]);

        return AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id, 'learner_profile_id' => $learner->id, 'role' => $role, 'text' => mb_substr($text, 0, 8000),
            'input' => $input, 'image_path' => $imagePath, 'rung' => $rung, 'sources' => $sources, 'flags' => $flags, 'extras' => $extras,
            'provider' => $response?->provider, 'model' => $response?->model,
            'tokens_in' => $response->inputTokens ?? 0, 'tokens_out' => $response->outputTokens ?? 0, 'cost_micro_usd' => $response->costMicroUsd ?? 0,
        ]);
    }
}
