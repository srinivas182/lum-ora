<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Lum\LumTutor;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChallengeAttempt;
use App\Models\LearnerProfile;
use Throwable;

/**
 * Lum's feedback on a venture plan (Sprint 23A, S23-4). It gives two or three
 * kind, specific suggestions for one step and never decides the pass or
 * writes the plan. It follows Lum's own rules (consent, switched on, the
 * plan's daily messages, AI budget) and is kept with the learner's Lum
 * conversations, so parents and safeguarding see it like any other chat.
 */
final class VentureCoach
{
    private const STEP = [
        'idea' => 'the idea (a name, the problem it solves, and the solution)',
        'customer' => 'the customer (who they are, where to find them, and notes from people the learner spoke to)',
        'price' => 'the price (cost to make one, selling price, monthly fixed costs and expected monthly sales)',
        'pitch' => 'the pitch (a short spoken-style pitch)',
    ];

    public function __construct(private readonly LumTutor $lum, private readonly AiGateway $ai, private readonly VentureEngine $engine) {}

    /**
     * Why feedback can't be given now, or null when it can.
     *
     * @return ?array{reason: string, message: string}
     */
    public function unavailable(LearnerProfile $learner): ?array
    {
        $why = $this->lum->unavailable($learner);

        return $why === null ? null : ['reason' => $why->reason, 'message' => $why->getMessage()];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{available: bool, reason: ?string, message: ?string, feedback: ?string, remaining: ?int}
     */
    public function feedback(LearnerProfile $learner, ChallengeAttempt $attempt, string $section, array $plan, string $lang): array
    {
        if (($why = $this->unavailable($learner)) !== null) {
            return ['available' => false, 'reason' => $why['reason'], 'message' => $why['message'], 'feedback' => null, 'remaining' => $this->lum->remainingToday($learner)];
        }
        $challenge = $attempt->challenge;
        $n = $this->engine->numbers($plan);
        $money = fn (?int $c): string => $c === null ? 'not worked out yet' : 'R'.number_format($c / 100, 2);
        $summary = 'Challenge: '.($challenge->title['en'] ?? '')."\nBrief: ".($challenge->brief['en'] ?? '')
            ."\nPlan (JSON): ".json_encode($plan, JSON_UNESCAPED_UNICODE)
            ."\nNumbers: profit per item {$money($n['profit_cents'])}, margin ".($n['margin'] ?? '—').'%, break-even '.($n['breakeven'] ?? '—').' items a month, monthly profit '.$money($n['monthly_cents']).'.';
        $language = $lang === 'zu' ? 'isiZulu' : 'English';
        $system = 'You are Lum, a warm coach for South African learners aged '.max(8, $learner->age()).' building a practice business plan in Lumora. '
            ."Give feedback on {$this->stepName($section)} only. Reply in {$language}, in at most 80 words: start with one specific thing that is good, "
            .'then give two short suggestions as questions or things to try. Use rand for money and local examples. '
            .'Never write the plan or the pitch for them, never give the answer to a check, never ask for or mention personal details, names of real people, contact details, or money from real customers. '
            .'If the plan is empty, encourage them to write a first try.';

        $conversation = AiConversation::query()->create(['learner_profile_id' => $learner->id, 'context_type' => 'venture', 'context_ref' => $challenge->uuid, 'last_message_at' => now()]);
        $question = AiMessage::query()->create(['ai_conversation_id' => $conversation->id, 'learner_profile_id' => $learner->id, 'role' => 'learner', 'text' => "Feedback on my venture plan: {$section}", 'input' => 'text', 'created_at' => now()]);
        try {
            $r = $this->ai->complete(new AiRequest('tutor_venture', $system, [['role' => 'user', 'content' => $summary]], maxTokens: 300, learnerId: $learner->id));
        } catch (Throwable $e) {
            report($e);
            $question->delete();
            $conversation->delete();

            return ['available' => false, 'reason' => 'offline', 'message' => 'Lumi is resting right now. Try again a bit later.', 'feedback' => null, 'remaining' => $this->lum->remainingToday($learner)];
        }
        $text = trim(strip_tags($r->text));
        AiMessage::query()->create(['ai_conversation_id' => $conversation->id, 'learner_profile_id' => $learner->id, 'role' => 'lumi', 'text' => $text, 'input' => 'text',
            'provider' => $r->provider, 'model' => $r->model, 'tokens_in' => $r->inputTokens, 'tokens_out' => $r->outputTokens, 'cost_micro_usd' => $r->costMicroUsd, 'extras' => ['venture' => $section], 'created_at' => now()]);

        return ['available' => true, 'reason' => null, 'message' => null, 'feedback' => $text, 'remaining' => $this->lum->remainingToday($learner)];
    }

    private function stepName(string $section): string
    {
        return self::STEP[$section] ?? self::STEP['idea'];
    }
}
