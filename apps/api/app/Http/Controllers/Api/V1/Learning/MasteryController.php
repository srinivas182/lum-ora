<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Badges\Badges;
use App\Domain\Billing\EntitlementService;
use App\Domain\Coach\CoachEngine;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Mastery\MasteryService;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Mastery per topic, badges and the week's coaching sessions (Sprint 4D). */
final class MasteryController extends Controller
{
    public function show(LearnerProfile $learner, MasteryService $mastery, LearnerSubjects $subjects, CoachEngine $coach, EntitlementService $entitlements): JsonResponse
    {
        Gate::authorize('view', $learner);
        $levels = $mastery->forLearner($learner);
        $mine = $subjects->current($learner)->pluck('name', 'id');
        $topics = Topic::query()->active()->where('grade_id', $learner->grade_id)->whereIn('subject_id', $mine->keys())->orderBy('subject_id')->orderBy('term')->orderBy('sequence')->get()
            ->map(fn (Topic $t): array => [
                'uuid' => $t->uuid, 'title' => $t->title, 'subject' => $mine->get($t->subject_id), 'term' => $t->term,
                'level' => $levels[$t->id]['level'] ?? 'not_started', 'review_due' => $levels[$t->id]['review_due'] ?? false,
            ]);
        // Catch-up topics from earlier grades with a level are listed too.
        $other = Topic::query()->whereIn('id', array_diff(array_keys($levels), $topics->pluck('id')->all()))->get()
            ->map(fn (Topic $t): array => ['uuid' => $t->uuid, 'title' => $t->title, 'subject' => null, 'term' => $t->term, 'level' => $levels[$t->id]['level'], 'review_due' => $levels[$t->id]['review_due']]);

        $badges = DB::table('badges')->leftJoin('learner_badges', fn ($j) => $j->on('learner_badges.badge_id', '=', 'badges.id')->where('learner_badges.learner_profile_id', $learner->id))
            ->where('badges.active', true)->orderBy('badges.sort')->get(['badges.key', 'badges.name', 'badges.description', 'badges.title', 'badges.about', 'badges.icon', 'learner_badges.earned_at', 'learner_badges.seen_at'])
            ->map(fn ($b): array => ['key' => $b->key, 'name' => $b->name, 'description' => $b->description, 'icon' => $b->icon, 'earned_at' => $b->earned_at, 'new' => $b->earned_at !== null && $b->seen_at === null] + Badges::words($b));

        $limit = $entitlements->limit($learner, 'lessons.weekly_limit');
        $events = Gate::allows('manage', $learner)
            ? DB::table('mastery_events')->join('topics', 'topics.id', '=', 'mastery_events.topic_id')->where('learner_profile_id', $learner->id)->latest('mastery_events.id')->limit(20)
                ->get(['topics.title', 'mastery_events.to', 'mastery_events.reason', 'mastery_events.created_at'])
            : null;

        return response()->json(['data' => [
            'topics' => $topics->concat($other)->values(),
            'badges' => $badges,
            'week' => ['used' => $coach->usedThisWeek($learner), 'limit' => $limit],
        ] + ($events !== null ? ['history' => $events] : [])]);
    }

    public function badgesSeen(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        DB::table('learner_badges')->where('learner_profile_id', $learner->id)->whereNull('seen_at')->update(['seen_at' => now()]);

        return response()->json(['data' => ['ok' => true]]);
    }
}
