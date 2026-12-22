<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Content\Moderation;
use App\Domain\Learners\LearnerSession;
use App\Domain\Lum\Safety;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ratings and reviews from verified sessions only (Sprint 18A, S18-2).
 *
 * A lesson or Help Now session can be rated once, within 14 days, when both
 * the learner and the teacher joined it. Stars alone are counted straight
 * away; a comment is scrubbed of contact details, moderated, and waits for
 * HQ before it shows. The average shows from 3 ratings.
 */
final class LessonReviews
{
    public const WINDOW_DAYS = 14;

    public const MIN_TO_SHOW = 3;

    public function __construct(private readonly Moderation $moderation, private readonly Safety $safety) {}

    public function canReview(Lesson $l): bool
    {
        return in_array($l->status, ['completed', 'released', 'disputed'], true)
            && $l->learner_joined_at !== null && $l->teacher_joined_at !== null
            && $l->endsAt()->gt(now()->subDays(self::WINDOW_DAYS))
            && ! DB::table('lesson_reviews')->where('lesson_id', $l->id)->exists();
    }

    public function submit(Lesson $l, LearnerProfile $learner, User $by, bool $asLearner, int $rating, ?string $comment): void
    {
        if (! $this->canReview($l)) {
            throw ValidationException::withMessages(['review' => 'Only a session you both joined can be rated, once, within 14 days.']);
        }
        if ($asLearner && $learner->age() < LessonBooking::APPROVAL_AGE) {
            throw ValidationException::withMessages(['review' => 'A grown-up rates lessons for learners under 13.']);
        }
        $comment = $comment !== null && trim($comment) !== '' ? mb_substr($this->safety->scrub(trim($comment), [$learner->first_name, $learner->last_name ?? null]), 0, 500) : null;
        $check = $comment !== null ? $this->moderation->check($comment) : ['pass' => true, 'method' => 'none', 'flagged' => []];
        DB::table('lesson_reviews')->insert(['lesson_id' => $l->id, 'teacher_profile_id' => $l->teacher_profile_id, 'by_user_id' => $by->id, 'by_role' => $asLearner ? 'learner' : 'parent',
            'rating' => max(1, min(5, $rating)), 'comment' => $comment, 'status' => $comment === null ? 'approved' : 'pending', 'moderation' => $check['pass'] ? $check['method'] : 'flagged',
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function reply(TeacherProfile $t, int $reviewId, string $text): void
    {
        $n = DB::table('lesson_reviews')->where('id', $reviewId)->where('teacher_profile_id', $t->id)->whereNull('reply')
            ->update(['reply' => mb_substr(trim($text), 0, 500), 'replied_at' => now(), 'updated_at' => now()]);
        if ($n === 0) {
            throw ValidationException::withMessages(['reply' => 'You can reply once to each review.']);
        }
    }

    public function decide(int $reviewId, bool $approve, User $by): void
    {
        DB::table('lesson_reviews')->where('id', $reviewId)->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by_user_id' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        activity('lessons')->causedBy($by)->withProperties(['review' => $reviewId, 'approved' => $approve])->event('review_decided')->log('Lesson review '.($approve ? 'approved' : 'rejected'));
    }

    /**
     * The public rating: average and count of ratings (comments rejected by HQ still count their stars), plus the latest approved comments.
     *
     * @return array{average: ?float, count: int, reviews: list<array<string, mixed>>}
     */
    public function summary(TeacherProfile $t): array
    {
        $stats = DB::table('lesson_reviews')->where('teacher_profile_id', $t->id)->selectRaw('count(*) as n, avg(rating) as avg')->first();
        $count = (int) ($stats->n ?? 0);
        $reviews = DB::table('lesson_reviews')->join('lessons', 'lessons.id', '=', 'lesson_reviews.lesson_id')->join('learner_profiles', 'learner_profiles.id', '=', 'lessons.learner_profile_id')
            ->where('lesson_reviews.teacher_profile_id', $t->id)->where('lesson_reviews.status', 'approved')->whereNotNull('lesson_reviews.comment')
            ->orderByDesc('lesson_reviews.id')->limit(5)->get(['lesson_reviews.rating', 'lesson_reviews.comment', 'lesson_reviews.reply', 'lesson_reviews.by_role', 'lesson_reviews.created_at', 'learner_profiles.first_name'])
            ->map(fn (object $r): array => ['rating' => (int) $r->rating, 'comment' => (string) $r->comment, 'reply' => $r->reply, 'by' => $r->by_role === 'parent' ? 'A parent' : (string) $r->first_name, 'when' => substr((string) $r->created_at, 0, 7)])->all();

        return ['average' => $count >= self::MIN_TO_SHOW ? round((float) $stats->avg, 1) : null, 'count' => $count, 'reviews' => $count >= self::MIN_TO_SHOW ? array_values($reviews) : []];
    }

    /**
     * Reviews of this teacher, for the teacher (with reply).
     *
     * @return list<array<string, mixed>>
     */
    public function forTeacher(TeacherProfile $t): array
    {
        return DB::table('lesson_reviews')->where('teacher_profile_id', $t->id)->whereIn('status', ['approved'])->orderByDesc('id')->limit(30)
            ->get(['id', 'rating', 'comment', 'reply', 'created_at'])->map(fn (object $r): array => ['id' => (int) $r->id, 'rating' => (int) $r->rating, 'comment' => $r->comment, 'reply' => $r->reply, 'when' => substr((string) $r->created_at, 0, 10)])->all();
    }

    /**
     * For HQ: comments waiting.
     *
     * @return list<array<string, mixed>>
     */
    public function pending(): array
    {
        return DB::table('lesson_reviews')->join('teacher_profiles', 'teacher_profiles.id', '=', 'lesson_reviews.teacher_profile_id')->where('lesson_reviews.status', 'pending')->orderBy('lesson_reviews.id')->limit(100)
            ->get(['lesson_reviews.id', 'lesson_reviews.rating', 'lesson_reviews.comment', 'lesson_reviews.moderation', 'lesson_reviews.by_role', 'lesson_reviews.created_at', 'teacher_profiles.display_name'])
            ->map(fn (object $r): array => ['id' => (int) $r->id, 'rating' => (int) $r->rating, 'comment' => (string) $r->comment, 'flagged' => $r->moderation === 'flagged', 'by' => $r->by_role, 'teacher' => (string) $r->display_name, 'at' => (string) $r->created_at])->all();
    }

    /** Whether the person in this request rates as the learner (own session) or as the parent. */
    public static function asLearner(?User $user, LearnerProfile $learner): bool
    {
        return $user !== null && LearnerSession::isLearner($user, $learner);
    }
}
