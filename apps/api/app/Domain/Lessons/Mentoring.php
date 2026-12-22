<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Notifications\Notifier;
use App\Domain\Progress\LearningDays;
use App\Domain\Strengths\StrengthMap;
use App\Models\Career;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\LessonNote;
use App\Models\Skill;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentoring (Sprint 20B).
 *
 * Discovery ranks approved mentors by how well their strength areas match the
 * learner's top 3 Strength Map areas, then by the careers the learner saved
 * (S20-3). Mentoring is for ages 13–18; every booking a learner makes waits
 * for the parent, and at most 2 sessions a week (S20-4). Sessions reuse the
 * lesson booking, wallet and room; a volunteer's session costs nothing (S20-5).
 * After a session the mentor or teacher writes notes the family can read (S20-6).
 */
final class Mentoring
{
    public const MIN_AGE = 13;

    public const MAX_AGE = 18;

    public const PER_WEEK = 2;

    public const NOTES_EDIT_HOURS = 48;

    public function __construct(private readonly LessonBooking $booking, private readonly StrengthMap $map, private readonly Notifier $notifier) {}

    public function allowed(LearnerProfile $learner): bool
    {
        $age = $learner->age();

        return $age >= self::MIN_AGE && $age <= self::MAX_AGE;
    }

    /** @return list<string> the learner's top Strength Map areas, strongest first */
    public function topAreas(LearnerProfile $learner, int $n = 3): array
    {
        $scores = collect($this->map->scores($learner))
            ->map(fn (array $s): float => $s['glow'] * 10 + (['high' => 3, 'medium' => 2, 'low' => 0][$s['confidence']] ?? 0) + (float) ($s['ability'] ?? 0) + (float) ($s['interest'] ?? 0))
            ->filter(fn (float $v): bool => $v > 0)->sortDesc();

        return array_slice(array_map('strval', $scores->keys()->all()), 0, $n);
    }

    /**
     * @param  array{area?: string|null, career?: string|null, language?: string|null, free?: bool}  $f
     * @return array{mentors: list<array<string, mixed>>, top_areas: list<array{key: string, name: string}>}
     */
    public function discover(LearnerProfile $learner, array $f, string $lang = 'en'): array
    {
        $top = $this->topAreas($learner);
        $saved = DB::table('saved_careers')->join('careers', 'careers.id', '=', 'saved_careers.career_id')->where('learner_profile_id', $learner->id)->pluck('careers.slug')->map(fn ($s): string => (string) $s)->all();
        $names = $this->areaNames($lang);
        $q = TeacherProfile::query()->where('kind', 'mentor')->where('status', 'approved');
        if (($f['area'] ?? null) !== null) {
            $q->whereJsonContains('areas', $f['area']);
        }
        if (($f['career'] ?? null) !== null) {
            $q->whereJsonContains('careers', $f['career']);
        }
        if (($f['language'] ?? null) !== null) {
            $q->whereJsonContains('languages', $f['language']);
        }
        if ($f['free'] ?? false) {
            $q->where('volunteer', true);
        }
        $rows = $q->limit(100)->get()->map(function (TeacherProfile $m) use ($top, $saved, $names): array {
            $areas = $m->areas ?? [];
            $score = 0;
            $why = [];
            foreach ($top as $rank => $key) {
                if (in_array($key, $areas, true)) {
                    $score += 30 - $rank * 10;
                    $why[] = $names[$key] ?? $key;
                }
            }
            $careers = array_values(array_intersect($m->careers ?? [], $saved));
            $score += count($careers) * 15;

            return $this->card($m, $names) + ['match' => $score, 'why_areas' => $why, 'why_careers' => $careers === [] ? [] : Career::query()->whereIn('slug', $careers)->pluck('title')->map(fn ($t): string => (string) $t)->all()];
        })->sortBy([['match', 'desc'], ['name', 'asc']])->values()->all();

        return ['mentors' => $rows, 'top_areas' => array_map(fn (string $k): array => ['key' => $k, 'name' => $names[$k] ?? $k], $top)];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function card(TeacherProfile $m, array $names = []): array
    {
        $names = $names !== [] ? $names : $this->areaNames('en');

        return ['id' => $m->id, 'name' => (string) $m->display_name, 'job_title' => $m->job_title, 'organisation' => $m->organisation, 'story' => $m->bio,
            'areas' => array_map(fn (string $k): array => ['key' => $k, 'name' => $names[$k] ?? $k], $m->areas ?? []),
            'careers' => Career::query()->whereIn('slug', $m->careers ?? [])->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all(),
            'languages' => $m->languages ?? [], 'province' => $m->province, 'volunteer' => $m->volunteer,
            'price_30' => $this->booking->price($m, 30), 'price_60' => $this->booking->price($m, 60),
            'initials' => collect(explode(' ', (string) $m->display_name))->map(fn (string $p): string => mb_substr($p, 0, 1))->filter()->take(2)->implode(''),
            'rating' => app(LessonReviews::class)->summary($m), 'next_free' => $this->booking->slots($m, 30, 7)[0] ?? null];
    }

    public function book(LearnerProfile $learner, User $by, bool $byLearner, TeacherProfile $mentor, string $focus, string $startsAt, int $minutes, ?string $note): Lesson
    {
        if ($mentor->kind !== 'mentor' || $mentor->status !== 'approved') {
            abort(404);
        }
        if (! $this->allowed($learner)) {
            throw ValidationException::withMessages(['learner' => 'Mentoring is for learners aged 13 to 18.']);
        }
        if (! in_array($minutes, LessonBooking::MINUTES, true)) {
            throw ValidationException::withMessages(['minutes' => 'Choose 30 or 60 minutes.']);
        }
        $start = Carbon::parse($startsAt)->setTimezone(LearningDays::ZONE);
        if (! in_array($start->toIso8601String(), $this->booking->slots($mentor, $minutes, LessonBooking::MAX_AHEAD_DAYS), true)) {
            throw ValidationException::withMessages(['starts_at' => 'That time isn’t free any more. Choose another.']);
        }
        $week = Lesson::query()->where('learner_profile_id', $learner->id)->where('kind', 'mentoring')->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereBetween('starts_at', [$start->copy()->startOfWeek()->utc(), $start->copy()->endOfWeek()->utc()])->count();
        if ($week >= self::PER_WEEK) {
            throw ValidationException::withMessages(['starts_at' => 'At most 2 mentoring sessions a week. Choose another week.']);
        }

        // Every booking a learner makes waits for the parent (under 18); a parent can book directly.
        return $this->booking->place($learner, $by, $mentor, ['kind' => 'mentoring', 'subject_id' => null, 'focus' => mb_substr(trim($focus), 0, 120)], $start, $minutes, $note, null, $byLearner);
    }

    /**
     * The mentor's (or teacher's) notes after a session; editable for 48 hours.
     *
     * @param  list<array{type: string, ref: string}>  $links
     */
    public function writeNotes(Lesson $lesson, User $author, string $summary, ?string $nextSteps, array $links): LessonNote
    {
        if ($lesson->teacher->user_id !== $author->id) {
            abort(404);
        }
        if (in_array($lesson->status, ['awaiting_parent', 'cancelled', 'refunded'], true) || $lesson->endsAt()->isFuture()) {
            throw ValidationException::withMessages(['notes' => 'Notes can be written after the session.']);
        }
        $existing = $lesson->notes;
        if ($existing !== null && $existing->editable_until->isPast()) {
            throw ValidationException::withMessages(['notes' => 'These notes can no longer be changed.']);
        }
        $clean = [];
        foreach (array_slice($links, 0, 6) as $l) {
            $ok = match ($l['type']) {
                'career' => Career::query()->where('slug', $l['ref'])->where('status', 'published')->exists(),
                'skill' => Skill::query()->where('key', $l['ref'])->where('status', 'published')->exists(),
                default => false,
            };
            if ($ok) {
                $clean[] = ['type' => $l['type'], 'ref' => $l['ref']];
            }
        }
        $first = $existing === null;
        $note = LessonNote::query()->updateOrCreate(['lesson_id' => $lesson->id], [
            'author_user_id' => $author->id, 'summary' => mb_substr(trim($summary), 0, 2000), 'next_steps' => $nextSteps !== null ? mb_substr(trim($nextSteps), 0, 1000) : null, 'links' => $clean,
            'editable_until' => $existing->editable_until ?? now()->addHours(self::NOTES_EDIT_HOURS),
        ]);
        activity('lessons')->causedBy($author)->performedOn($lesson)->event('session_notes_saved')->log('Session notes saved');
        if ($first) {
            $kind = $lesson->kind === 'mentoring' ? 'mentoring session' : 'lesson';
            $msg = ['title' => "Notes from {$lesson->teacher->display_name}", 'body' => "After the {$kind}: ".mb_substr($note->summary, 0, 120), 'url' => $lesson->kind === 'mentoring' ? '/learn/mentors' : '/learn/teachers'];
            $this->notifier->send($lesson->learner, 'lesson_update', $msg);
            if ($lesson->learner->guardian !== null) {
                $this->notifier->send($lesson->learner->guardian, 'lesson_update', $msg + ['url' => '/parent']);
            }
        }

        return $note;
    }

    /** @return list<array{type: string, ref: string, title: string}> */
    public function linkOptions(): array
    {
        return [...Career::query()->where('status', 'published')->orderBy('title')->get(['slug', 'title'])->map(fn (Career $c): array => ['type' => 'career', 'ref' => $c->slug, 'title' => $c->title])->all(),
            ...Skill::query()->where('status', 'published')->orderBy('sort')->get(['key', 'name'])->map(fn (Skill $s): array => ['type' => 'skill', 'ref' => $s->key, 'title' => (string) ($s->name['en'] ?? $s->key)])->all()];
    }

    /** @return array<string, string> */
    private function areaNames(string $lang): array
    {
        $out = [];
        foreach (DB::table('strength_areas')->get(['key', 'name']) as $a) {
            $n = (array) json_decode((string) $a->name, true);
            $out[(string) $a->key] = (string) ($n[$lang] ?? $n['en'] ?? $a->key);
        }

        return $out;
    }
}
