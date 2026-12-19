<?php

declare(strict_types=1);

namespace App\Domain\Coach;

use App\Models\CoachSession;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Offline coaching in the app (Sprint 4A): the next two topics in the plan,
 * with their explanation, worked examples and about 30 questions, so the
 * app can coach without a connection. Questions carry their answers so the
 * app can give feedback offline; the server re-marks every answer when they
 * sync, and only the server's marks count.
 */
final class OfflinePack
{
    public const QUESTIONS = 30;

    public function __construct(private readonly CoachEngine $coach) {}

    /** @return array<string, mixed> */
    public function build(LearnerProfile $learner): array
    {
        $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->value('id');
        $topicIds = $plan === null ? collect() : DB::table('plan_items')->where('learner_plan_id', $plan)->where('status', 'todo')
            ->whereExists(fn ($q) => $q->from('content_items')->whereColumn('content_items.topic_id', 'plan_items.topic_id')->where('type', 'practice_item')->where('status', 'published'))
            ->orderBy('subject_id')->orderBy('position')->limit(2)->pluck('topic_id');

        $topics = Topic::query()->whereIn('id', $topicIds)->get()->map(function (Topic $t) use ($learner): array {
            $items = ContentItem::query()->with('publishedVersion')->where('topic_id', $t->id)->where('status', 'published')->where('language', 'en')->get();
            $practice = $items->where('type', 'practice_item')->shuffle()->take(self::QUESTIONS);

            return [
                'uuid' => $t->uuid,
                'title' => $t->title,
                'level' => $this->coach->startLevel($learner, $t),
                'explanation' => ($e = $items->firstWhere('type', 'explanation')) ? ['uuid' => $e->uuid, 'body' => $e->publishedVersion?->body] : null,
                'worked_examples' => $items->where('type', 'worked_example')->values()->map(fn (ContentItem $i): array => ['uuid' => $i->uuid, 'body' => $i->publishedVersion?->body]),
                'questions' => $practice->values()->map(fn (ContentItem $i): array => [
                    'uuid' => $i->uuid, 'version' => $i->published_version_id, 'difficulty' => $i->difficulty, 'body' => $i->publishedVersion?->body,
                ]),
            ];
        })->values();

        return ['generated_at' => now()->toIso8601String(), 'length' => CoachEngine::LENGTH[$learner->world()->value], 'topics' => $topics];
    }

    /**
     * Records a session done offline. Every answer is re-marked here.
     *
     * @param  list<array{item: string, version?: int|null, response: array<string, mixed>, ms?: int|null, answered_at: string}>  $answers
     */
    public function sync(LearnerProfile $learner, Topic $topic, string $clientId, array $answers, bool $explanationSeen): CoachSession
    {
        $existing = CoachSession::query()->where('learner_profile_id', $learner->id)->where('source', 'offline')->where('state->client_id', $clientId)->first();
        if ($existing !== null) {
            return $existing; // A retry after a dropped connection.
        }
        $level = $this->coach->startLevel($learner, $topic);
        $session = CoachSession::query()->create([
            'learner_profile_id' => $learner->id, 'topic_id' => $topic->id, 'language' => 'en', 'status' => 'in_progress', 'source' => 'offline',
            'level_start' => $level, 'level_end' => $level, 'explanation_seen' => $explanationSeen,
            'state' => ['difficulty' => $level, 'right' => 0, 'wrong' => 0, 'current' => null, 'asked' => [], 'length' => count($answers), 'client_id' => $clientId],
            'started_at' => isset($answers[0]['answered_at']) ? Carbon::parse($answers[0]['answered_at']) : now(),
        ]);

        foreach ($answers as $a) {
            $item = ContentItem::query()->where('uuid', $a['item'])->where('topic_id', $topic->id)->first();
            if ($item === null) {
                continue;
            }
            $version = isset($a['version']) ? ContentVersion::query()->where('content_item_id', $item->id)->find($a['version']) : null;
            $version ??= $item->publishedVersion;
            if ($version === null) {
                continue;
            }
            $state = $session->state;
            $state['current'] = $item->id;
            $session->update(['state' => $state]);
            $when = Carbon::parse($a['answered_at']);
            $this->coach->answer($session->refresh(), $item->uuid, $a['response'], $a['ms'] ?? null, $when->isFuture() ? now() : $when, $version);
            $session->refresh();
            if ($session->status === 'done') {
                break;
            }
        }
        $this->coach->finish($session->refresh());

        return $session->refresh();
    }

    /** @throws ValidationException */
    public function topic(LearnerProfile $learner, string $uuid): Topic
    {
        return Topic::query()->where('uuid', $uuid)->first() ?? throw ValidationException::withMessages(['topic' => 'Unknown topic.']);
    }
}
