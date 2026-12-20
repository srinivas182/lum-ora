<?php

declare(strict_types=1);

namespace App\Domain\Badges;

use App\Domain\Avatar\AvatarService;
use App\Domain\Notifications\Notifier;
use App\Models\AvatarItem;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\DB;

/**
 * Badges engine (Sprint 10C, spec §4.3; S10-5). Badges are data: a rule
 * `{event, count}` and, optionally, an avatar item they unlock. No points:
 * each badge marks a real step (a topic mastered, a first build, a whole
 * skill). Awarding is idempotent; a new badge sends the `new_badge` in-app
 * notification and comes back as a celebration for the screen that earned it.
 */
final class Badges
{
    /** Events a badge rule can count (HQ can add badges on any of these). */
    public const EVENTS = ['games_played', 'topic_mastered', 'challenge_passed', 'lab_passed', 'make_passed', 'level_complete', 'skill_complete', 'skills_tried'];

    /** Events awarded directly by the learning code (wording and avatar item editable; the rule is fixed). */
    public const FIXED_EVENTS = ['session_done', 'term_complete'];

    public function __construct(private readonly AvatarService $avatars, private readonly Notifier $notifier) {}

    /**
     * Awards one badge by key. Returns the celebration when it is new.
     *
     * @param  array<string, mixed>  $context
     * @return ?array{key: string, icon: string, title: array{en: string, zu: string}, about: array{en: string, zu: string}, item: ?array{key: string, name: string}}
     */
    public function award(LearnerProfile $learner, string $key, array $context = []): ?array
    {
        $badge = DB::table('badges')->where('key', $key)->where('active', true)->first();
        if ($badge === null) {
            return null;
        }
        $new = DB::table('learner_badges')->insertOrIgnore(['learner_profile_id' => $learner->id, 'badge_id' => $badge->id, 'context' => json_encode($context), 'earned_at' => now()]) === 1;
        if (! $new) {
            return null;
        }
        ['title' => $title, 'about' => $about] = self::words($badge);
        $item = null;
        if ($badge->avatar_item_key !== null && ($model = AvatarItem::query()->where('key', $badge->avatar_item_key)->where('active', true)->first()) !== null
            && $this->avatars->grant($learner, $model, null, "Badge: {$badge->key}", 'milestone')) {
            $item = ['key' => $model->key, 'name' => $model->name];
        }
        $this->notifier->send($learner, 'new_badge', [
            'title' => 'New badge: '.$title['en'], 'body' => $about['en'], 'url' => '/learn/portfolio',
        ]);

        return ['key' => (string) $badge->key, 'icon' => (string) $badge->icon, 'title' => $title, 'about' => $about, 'item' => $item];
    }

    /**
     * After a Workbench pass: counts the learner's progress and awards every
     * badge whose rule is now met.
     *
     * @return list<array{key: string, icon: string, title: array{en: string, zu: string}, about: array{en: string, zu: string}, item: ?array{key: string, name: string}}>
     */
    public function afterWorkbench(LearnerProfile $learner): array
    {
        return $this->check($learner, $this->workbenchCounts($learner));
    }

    /**
     * Awards every active badge whose `{event, count}` rule the counts meet.
     *
     * @param  array<string, int>  $counts
     * @return list<array{key: string, icon: string, title: array{en: string, zu: string}, about: array{en: string, zu: string}, item: ?array{key: string, name: string}}>
     */
    public function check(LearnerProfile $learner, array $counts): array
    {
        $out = [];
        foreach (DB::table('badges')->where('active', true)->whereNotNull('rule')->orderBy('sort')->get() as $badge) {
            $rule = (array) json_decode((string) $badge->rule, true);
            $event = (string) ($rule['event'] ?? '');
            if (isset($counts[$event]) && $counts[$event] >= (int) ($rule['count'] ?? 1)) {
                $c = $this->award($learner, (string) $badge->key, ['event' => $event, 'count' => $counts[$event]]);
                if ($c !== null) {
                    $out[] = $c;
                }
            }
        }

        return $out;
    }

    /**
     * Badges earned but not yet celebrated (e.g. a topic mastered in a test),
     * for the next screen the learner opens.
     *
     * @return list<array{key: string, icon: string, title: array{en: string, zu: string}, about: array{en: string, zu: string}, item: ?array{key: string, name: string}}>
     */
    public function unseen(LearnerProfile $learner): array
    {
        return DB::table('learner_badges')->join('badges', 'badges.id', '=', 'learner_badges.badge_id')
            ->leftJoin('avatar_items', 'avatar_items.key', '=', 'badges.avatar_item_key')
            ->where('learner_badges.learner_profile_id', $learner->id)->whereNull('learner_badges.seen_at')
            ->orderBy('learner_badges.earned_at')->get(['badges.key', 'badges.icon', 'badges.title', 'badges.about', 'badges.name', 'badges.description', 'avatar_items.key as item_key', 'avatar_items.name as item_name'])
            ->map(fn (object $b): array => ['key' => (string) $b->key, 'icon' => (string) $b->icon] + self::words($b)
                + ['item' => $b->item_key !== null ? ['key' => (string) $b->item_key, 'name' => (string) $b->item_name] : null])->values()->all();
    }

    /**
     * A badge's wording in both languages (isiZulu falls back to English).
     *
     * @return array{title: array{en: string, zu: string}, about: array{en: string, zu: string}}
     */
    public static function words(object $badge): array
    {
        $pick = function (mixed $json, mixed $fallback): array {
            $v = is_string($json) ? json_decode($json, true) : null;
            $en = is_array($v) && is_string($v['en'] ?? null) && $v['en'] !== '' ? $v['en'] : (is_string($fallback) ? $fallback : '');
            $zu = is_array($v) && is_string($v['zu'] ?? null) && $v['zu'] !== '' ? $v['zu'] : $en;

            return ['en' => $en, 'zu' => $zu];
        };

        return ['title' => $pick($badge->title ?? null, $badge->name ?? ''), 'about' => $pick($badge->about ?? null, $badge->description ?? '')];
    }

    /** @return array<string, int> */
    public function workbenchCounts(LearnerProfile $learner): array
    {
        $passed = DB::table('challenge_attempts')->join('challenges', 'challenges.id', '=', 'challenge_attempts.challenge_id')->join('skill_levels', 'skill_levels.id', '=', 'challenges.skill_level_id')
            ->where('challenge_attempts.learner_profile_id', $learner->id)->whereNotNull('challenge_attempts.passed_at')
            ->select('challenges.id', 'challenges.engine', 'challenges.skill_level_id', 'skill_levels.skill_id')->distinct()->get();
        $published = DB::table('challenges')->join('skill_levels', 'skill_levels.id', '=', 'challenges.skill_level_id')->where('challenges.status', 'published')
            ->select('challenges.id', 'challenges.skill_level_id', 'skill_levels.skill_id')->get();
        $passedIds = $passed->pluck('id')->all();
        $complete = fn (string $group): int => $published->groupBy($group)->filter(fn ($items, $id): bool => $passed->contains($group, $id) && $items->every(fn (object $c): bool => in_array($c->id, $passedIds, true)))->count();

        return [
            'challenge_passed' => $passed->count(),
            'lab_passed' => $passed->where('engine', 'lab')->count(),
            'make_passed' => $passed->where('engine', 'make')->count(),
            'level_complete' => $complete('skill_level_id'),
            'skill_complete' => $complete('skill_id'),
            'skills_tried' => $passed->pluck('skill_id')->unique()->count(),
        ];
    }
}
