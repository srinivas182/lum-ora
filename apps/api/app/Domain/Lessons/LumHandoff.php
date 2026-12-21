<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LearnerProfile;
use Throwable;

/**
 * Lum AI → "Ask a teacher" (Sprint 17C, S17-6). Drafts a short summary of what
 * the learner is stuck on from one Lum conversation. The learner edits and
 * approves it in the booking form; only that approved text reaches the teacher
 * (stored on the lesson as `lum_summary`). Nothing else from the chat is shared.
 */
final class LumHandoff
{
    private const SYSTEM = 'You help a South African school learner ask a human teacher for help. From the chat between the learner and Lum (an AI tutor), write 2 to 4 short sentences in the first person, as the learner, saying: the subject and topic, what they are stuck on, and what they already tried. Plain words, no names, no personal details, no contact details, nothing about feelings or home life. Reply with JSON: {"summary": "..."}';

    public function __construct(private readonly AiGateway $ai) {}

    /** @return array{summary: string, subject: ?string, drafted: bool} */
    public function draft(LearnerProfile $learner, AiConversation $conversation): array
    {
        $conversation->loadMissing('topic.subject');
        $subject = $conversation->topic?->subject?->code;
        $messages = AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderByDesc('id')->limit(12)->get()->reverse()->values();
        $transcript = $messages->map(fn (AiMessage $m): string => ($m->role === 'user' ? 'Learner' : 'Lum').': '.mb_substr($m->text, 0, 600))->implode("\n");
        $topic = $conversation->topic !== null ? 'Topic: '.$conversation->topic->title."\n" : '';
        $fallback = $conversation->topic !== null ? 'I need help with '.$conversation->topic->title.'.' : 'I need help with what I asked Lum about.';
        if ($transcript === '') {
            return ['summary' => $fallback, 'subject' => $subject, 'drafted' => false];
        }
        try {
            $json = $this->ai->complete(new AiRequest('tutor_handoff', self::SYSTEM, [['role' => 'user', 'content' => $topic.$transcript]], maxTokens: 300, json: true, learnerId: $learner->id))->json();
            $summary = trim((string) ($json['summary'] ?? ''));
        } catch (Throwable) {
            $summary = '';
        }

        return ['summary' => $summary !== '' ? mb_substr($summary, 0, 1500) : $fallback, 'subject' => $subject, 'drafted' => $summary !== ''];
    }
}
