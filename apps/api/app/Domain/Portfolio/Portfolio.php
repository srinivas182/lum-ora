<?php

declare(strict_types=1);

namespace App\Domain\Portfolio;

use App\Domain\Badges\Badges;
use App\Domain\Workbench\Workbench;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use Illuminate\Support\Facades\DB;

/**
 * Portfolio v1 (Sprint 10C, spec §4.4; S10-6): one place that shows what a
 * learner has made and earned. Projects (builds with their picture, labs with
 * their trials, makes with their passed photos, video or voice and the
 * reflection), badges, avatar items earned, and milestone counts. Families
 * see the same page; only passed evidence is ever listed.
 */
final class Portfolio
{
    public function __construct(private readonly Workbench $workbench, private readonly Badges $badges) {}

    /** @return array<string, mixed> */
    public function show(LearnerProfile $learner): array
    {
        $items = PortfolioItem::query()->where('learner_profile_id', $learner->id)->where('kind', 'challenge')->latest('updated_at')->latest('id')->get();
        $challenges = Challenge::query()->with('level.skill')->whereIn('uuid', $items->pluck('ref'))->get()->keyBy('uuid');
        $projects = $items->map(function (PortfolioItem $item) use ($challenges, $learner): ?array {
            $challenge = $challenges->get($item->ref);
            if ($challenge === null) {
                return null;
            }
            $snapshot = $item->snapshot ?? [];
            $project = [
                'uuid' => $item->uuid, 'challenge' => $challenge->uuid, 'engine' => $challenge->engine, 'title' => $item->title, 'summary' => $item->summary,
                'skill' => ['key' => $challenge->level->skill->key, 'icon' => $challenge->level->skill->icon], 'done_at' => $item->updated_at?->toIso8601String(),
            ];

            return $project + match ($challenge->engine) {
                'make' => $this->make($learner, $challenge),
                'lab' => ['lab' => $this->lab($challenge, $snapshot)],
                // Sprint 19: code shows the program; design shows the artwork.
                'code' => ['code' => ['kind' => (string) ($challenge->scene['kind'] ?? 'output'), 'program' => (string) ($snapshot['design']['code'] ?? $snapshot['stats']['code'] ?? '')]],
                'design' => ['design' => ['artboard' => $challenge->scene['artboard'] ?? null, 'doc' => $snapshot['design'] ?? null]],
                // Sprint 23A: the venture plan and its numbers.
                'venture' => ['venture' => ['sections' => (array) ($challenge->scene['sections'] ?? []), 'plan' => $snapshot['design'] ?? null]],
                default => ['build' => ['scene' => $snapshot['scene'] ?? null, 'design' => $snapshot['design'] ?? null, 'stats' => $snapshot['stats'] ?? null]],
            };
        })->filter()->values()->all();

        $badges = DB::table('learner_badges')->join('badges', 'badges.id', '=', 'learner_badges.badge_id')->where('learner_profile_id', $learner->id)->where('badges.active', true)
            ->orderByDesc('earned_at')->get(['badges.key', 'badges.icon', 'badges.name', 'badges.description', 'badges.title', 'badges.about', 'learner_badges.earned_at'])
            ->map(fn (object $b): array => ['key' => (string) $b->key, 'icon' => (string) $b->icon, 'earned_at' => (string) $b->earned_at] + Badges::words($b))->values()->all();
        $still = DB::table('badges')->where('active', true)->whereNotIn('key', array_column($badges, 'key'))->orderBy('sort')
            ->get(['key', 'icon', 'name', 'description', 'title', 'about'])->map(fn (object $b): array => ['key' => (string) $b->key, 'icon' => (string) $b->icon] + Badges::words($b))->values()->all();

        $items = DB::table('learner_avatar_items')->join('avatar_items', 'avatar_items.id', '=', 'learner_avatar_items.avatar_item_id')
            ->where('learner_profile_id', $learner->id)->where('learner_avatar_items.source', 'milestone')->orderByDesc('learner_avatar_items.id')
            ->get(['avatar_items.key', 'avatar_items.name'])->map(fn (object $i): array => ['key' => (string) $i->key, 'name' => (string) $i->name])->values()->all();
        $counts = $this->badges->workbenchCounts($learner);

        return [
            'projects' => $projects,
            'badges' => $badges,
            'still_to_earn' => $still,
            'avatar_items' => $items,
            'milestones' => [
                'topics_mastered' => DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->where('level', 'mastered')->count(),
                'challenges' => $counts['challenge_passed'],
                'labs' => $counts['lab_passed'],
                'makes' => $counts['make_passed'],
                'skills_complete' => $counts['skill_complete'],
                'learning_days' => DB::table('learning_days')->where('learner_profile_id', $learner->id)->count(),
            ],
        ];
    }

    /**
     * A lab's results table and the conclusion the learner picked.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array{model: ?string, variables: list<array<string, mixed>>, results: list<array<string, mixed>>, question: ?array<string, string>, answer: ?array<string, string>}
     */
    private function lab(Challenge $challenge, array $snapshot): array
    {
        $test = collect($challenge->tests)->firstWhere('key', 'answer');
        $picked = $snapshot['design']['answer'] ?? null;
        $options = is_array($test) ? (array) ($test['options'] ?? []) : [];
        $results = $snapshot['stats']['results'] ?? [];

        return [
            'model' => is_string($challenge->scene['model'] ?? null) ? $challenge->scene['model'] : null,
            'variables' => array_values((array) ($challenge->scene['variables'] ?? [])),
            'results' => is_array($results) ? array_values($results) : [],
            'question' => is_array($test) && is_array($test['question'] ?? null) ? $test['question'] : null,
            'answer' => is_int($picked) && is_array($options[$picked] ?? null) ? $options[$picked] : null,
        ];
    }

    /** @return array{make: array{evidence: list<array<string, mixed>>, reflection: ?string}} */
    private function make(LearnerProfile $learner, Challenge $challenge): array
    {
        $attempt = ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->where('challenge_id', $challenge->id)->whereNotNull('passed_at')->latest('passed_at')->first();
        if ($attempt === null) {
            return ['make' => ['evidence' => [], 'reflection' => null]];
        }
        $picked = array_map('strval', (array) ($attempt->design['evidence'] ?? []));
        $evidence = array_values(array_filter($this->workbench->evidence($learner, $attempt, 'en'), fn (array $e): bool => $e['status'] === 'passed' && in_array($e['uuid'], $picked, true)));

        return ['make' => ['evidence' => array_map(fn (array $e): array => array_diff_key($e, ['reason' => true, 'status' => true]), $evidence), 'reflection' => is_string($attempt->design['reflection'] ?? null) ? $attempt->design['reflection'] : null]];
    }
}
