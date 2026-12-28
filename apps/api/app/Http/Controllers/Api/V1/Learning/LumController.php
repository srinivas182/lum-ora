<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Learners\AgeWorld;
use App\Domain\Lum\Glossary;
use App\Domain\Lum\LumTutor;
use App\Domain\Lum\LumUnavailable;
use App\Domain\Speech\SpeechService;
use App\Domain\Speech\SpeechToText;
use App\Domain\Speech\VoiceLanguages;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Lum AI for learners (Sprint 5C) and, under 14, their parent's view of it. */
final class LumController extends Controller
{
    public function __construct(private readonly LumTutor $lum) {}

    /** Whether Lum can help now, and how many messages are left today. */
    public function status(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $why = $this->lum->unavailable($learner);

        return response()->json(['data' => [
            'available' => $why === null || $why->reason === 'limit',
            'reason' => $why?->reason,
            'message' => $why?->getMessage(),
            'remaining_today' => $this->lum->remainingToday($learner),
            'voice' => app(ConsentLedger::class)->isGranted($learner, ConsentPurpose::VoiceInput),
            'server_voice' => app(SpeechToText::class)->available(),
        ]]);
    }

    public function ask(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate([
            'text' => ['required_without:image', 'nullable', 'string', 'max:1500'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
            'input' => ['nullable', 'in:text,voice,photo'],
            'conversation' => ['nullable', 'uuid'],
            'context' => ['nullable', 'array'],
            'context.type' => ['nullable', 'in:free,item,topic'],
            'context.item' => ['nullable', 'uuid'],
            'context.topic' => ['nullable', 'uuid'],
            'context.attempts' => ['nullable', 'integer', 'min:0', 'max:50'],
            'context.finished' => ['nullable', 'boolean'],
            'context.tool' => ['nullable', 'in:summarise,quiz,explain_differently,flashcards'],
            'context.language' => ['nullable', 'string', 'max:4'],
            'context.explain' => ['nullable', 'boolean'],
            'context.response' => ['nullable'],
        ]);
        $conversation = isset($data['conversation']) ? AiConversation::query()->where('uuid', $data['conversation'])->where('learner_profile_id', $learner->id)->first() : null;
        try {
            $result = $this->lum->ask($learner, $conversation, trim((string) ($data['text'] ?? '')), (array) ($data['context'] ?? []), $data['input'] ?? ($request->hasFile('image') ? 'photo' : 'text'), $request->file('image'));
        } catch (LumUnavailable $e) {
            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], $e->reason === 'limit' ? 429 : 423);
        }

        return response()->json(['data' => [
            'conversation' => $result['conversation']->uuid,
            'question' => $this->message($result['question']),
            'reply' => $this->message($result['reply']),
            'remaining_today' => $this->lum->remainingToday($learner),
        ]], 201);
    }

    /** Short voice clip from the app → text the learner checks before sending. */
    public function transcribe(Request $request, LearnerProfile $learner, SpeechToText $stt): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless(app(ConsentLedger::class)->isGranted($learner, ConsentPurpose::VoiceInput), 403, 'Voice needs a grown-up’s permission.');
        // Sprint 24A: webm (Opus) from browsers whose own recogniser doesn't know the language.
        $data = $request->validate(['audio' => ['required', 'file', 'max:1024'], 'format' => ['required', 'in:amr-wb,wav,webm'], 'language' => ['nullable', 'string', 'max:4']]);
        $voices = app(VoiceLanguages::class);
        $language = isset($data['language']) && ($data['language'] === 'en' || $voices->allowed($learner, (string) $data['language'])) ? (string) $data['language'] : $voices->resolve($learner);
        try {
            $text = $stt->transcribe((string) file_get_contents((string) $data['audio']->getRealPath()), $data['format'], $language);
        } catch (\RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'I couldn’t hear that. Try typing instead.'], 422);
        }

        return response()->json(['data' => ['text' => $text]]);
    }

    /** Sprint 24A: Lum's own saved reply read aloud in its language's server voice (never text from the device). */
    public function speak(Request $request, LearnerProfile $learner, AiMessage $message, SpeechService $speech): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($message->learner_profile_id === $learner->id && $message->role === 'lumi' && empty($message->flags['withdrawn']), 404);
        $language = (string) ($message->extras['language'] ?? 'en');
        $text = trim((string) preg_replace('/[*_#>`]+/', '', $message->text));
        $url = $speech->clipUrl(mb_substr($text, 0, 3000), $language);

        return response()->json(['data' => $url === null ? ['source' => 'device', 'language' => $language] : ['source' => 'server', 'url' => $url, 'language' => $language]]);
    }

    /**
     * "Explain this" (Sprint 6B) on a question or a wrong answer: explains the
     * learner's own answer step by step after they answered, or what the
     * question asks (never the answer) before.
     */
    public function explain(Request $request, LearnerProfile $learner): JsonResponse
    {
        $data = $request->validate([
            'item' => ['required', 'uuid'],
            'response' => ['nullable'],
            'language' => ['nullable', 'string', 'max:4'],
            'conversation' => ['nullable', 'uuid'],
        ]);
        $request->merge([
            'text' => ($data['language'] ?? 'en') === 'zu' ? 'Ngicela uchaze lo mbuzo.' : 'Explain this question.',
            'input' => 'text',
            'context' => ['type' => 'item', 'item' => $data['item'], 'explain' => true, 'finished' => array_key_exists('response', $data) && $data['response'] !== null,
                'attempts' => array_key_exists('response', $data) && $data['response'] !== null ? 1 : 0, 'response' => $data['response'] ?? null, 'language' => $data['language'] ?? 'en'],
        ]);

        return $this->ask($request, $learner);
    }

    /**
     * Learners and parents can report Lumi's wording (Sprint 6B): the reply is
     * withdrawn, the subject terms in it count towards replacing their
     * glossary entries, and the learner can ask Lumi to say it another way.
     */
    public function report(Request $request, LearnerProfile $learner, AiMessage $message, Glossary $glossary): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($message->learner_profile_id === $learner->id && $message->role === 'lumi', 404);
        $message->update(['flags' => ['reported' => true, 'withdrawn' => true] + (array) $message->flags]);
        $conversation = AiConversation::query()->find($message->ai_conversation_id);
        $language = $message->extras['language'] ?? null;
        if (is_string($language) && $conversation?->topic_id !== null) {
            $subjectId = (int) DB::table('topics')->where('id', $conversation->topic_id)->value('subject_id');
            $glossary->report($subjectId, $language, array_values(array_filter((array) ($message->extras['terms'] ?? []), 'is_string')));
        }

        return response()->json(['data' => ['withdrawn' => true]]);
    }

    /** Thumbs up or down on a Lumi reply, with an optional reason (Sprint 6A; feeds HQ quality review). */
    public function feedback(Request $request, LearnerProfile $learner, AiMessage $message): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($message->learner_profile_id === $learner->id && $message->role === 'lumi', 404);
        $data = $request->validate(['feedback' => ['required', 'in:up,down'], 'reason' => ['nullable', 'in:wrong,confusing,too_long,not_helpful,unkind']]);
        $message->update(['feedback' => $data['feedback'], 'feedback_reason' => $data['feedback'] === 'down' ? ($data['reason'] ?? null) : null]);

        return response()->json(['data' => ['feedback' => $message->feedback]]);
    }

    /** Keep a conversation (and its photos) for 12 months. */
    public function save(LearnerProfile $learner, AiConversation $conversation): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($conversation->learner_profile_id === $learner->id, 404);
        $conversation->update(['saved' => true]);

        return response()->json(['data' => ['saved' => true]]);
    }

    /**
     * Conversations: the learner's own; a parent sees them while the child is under 14 (§6).
     */
    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        if (! $this->mayRead($request, $learner)) {
            // From 14 (S6-1): the parent sees how much Lumi is used and any safety alerts, never the chats.
            $week = now('Africa/Johannesburg')->startOfWeek()->utc();

            return response()->json(['data' => [], 'meta' => ['private' => true,
                'messages_this_week' => AiMessage::query()->where('learner_profile_id', $learner->id)->where('role', 'learner')->where('created_at', '>=', $week)->count(),
                'safety_alerts' => AiConversation::query()->where('learner_profile_id', $learner->id)->where('flagged', true)->where('created_at', '>=', now()->subDays(30))->count(),
            ]]);
        }
        $list = AiConversation::query()->with('topic:id,title')->where('learner_profile_id', $learner->id)->latest('last_message_at')->limit(50)->get();

        return response()->json(['data' => $list->map(fn (AiConversation $c): array => [
            'uuid' => $c->uuid, 'topic' => $c->topic?->title, 'context_type' => $c->context_type, 'saved' => $c->saved, 'flagged' => $c->flagged,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'first' => AiMessage::query()->where('ai_conversation_id', $c->id)->where('role', 'learner')->orderBy('id')->value('text'),
        ]), 'meta' => ['private' => false]]);
    }

    public function show(Request $request, LearnerProfile $learner, AiConversation $conversation): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($conversation->learner_profile_id === $learner->id, 404);
        abort_unless($this->mayRead($request, $learner), 403, 'From 14, Lum AI chats are private to the learner.');

        return response()->json(['data' => [
            'uuid' => $conversation->uuid, 'saved' => $conversation->saved,
            'messages' => $conversation->messages()->orderBy('id')->get()->map(fn (AiMessage $m): array => $this->message($m)),
        ]]);
    }

    /** The learner always; a parent only while the child is under 14 (S6-1). */
    private function mayRead(Request $request, LearnerProfile $learner): bool
    {
        $user = $request->user();
        $isLearner = $user !== null && $learner->user_id === $user->id;
        $childSession = $user !== null && $user->canUseAbility('learner:'.$learner->uuid) && ! $user->canUseAbility('guardian');

        return $isLearner || $childSession || $learner->world() !== AgeWorld::Future;
    }

    /** @return array<string, mixed> */
    private function message(AiMessage $m): array
    {
        return [
            'uuid' => $m->uuid, 'role' => $m->role, 'text' => $m->text, 'input' => $m->input, 'rung' => $m->rung,
            'sources' => $m->sources ?? [], 'helplines' => (bool) ($m->flags['helplines'] ?? false),
            'choices' => $m->extras['choices'] ?? [], 'tool' => $m->extras['tool'] ?? null, 'feedback' => $m->feedback,
            'language' => $m->extras['language'] ?? 'en', 'withdrawn' => (bool) ($m->flags['withdrawn'] ?? false),
            'has_image' => $m->image_path !== null && Storage::disk('local')->exists($m->image_path),
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }
}
