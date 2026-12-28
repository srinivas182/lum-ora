<?php

declare(strict_types=1);

namespace App\Domain\Competitions;

use App\Domain\Access\Role;
use App\Domain\Family\Approvals;
use App\Domain\Learners\AgeWorld;
use App\Domain\Notifications\Notifier;
use App\Domain\Sponsors\Sponsors;
use App\Domain\Workbench\Workbench;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\LearnerProfile;
use App\Models\Skill;
use App\Models\SkillLevel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Competitions (Sprint 19C, S19-4).
 *
 * Learners work on a hidden Workbench challenge (the same design canvas or
 * code lab as the skills), then submit a copy of their work before the
 * closing date. Under 13 the parent approves the submission. After closing,
 * each entry goes to 2 judges in rotation; a judge who knows the entrant
 * declares a conflict and the next judge takes it. Judges see only an
 * anonymous code. HQ checks the scores and publishes the results.
 */
final class Competitions
{
    public const APPROVAL_AGE = 13;

    public const JUDGES_PER_ENTRY = 2;

    public const ARTBOARDS = ['poster' => ['w' => 600, 'h' => 800, 'label' => 'Poster'], 'phone' => ['w' => 360, 'h' => 720, 'label' => 'Phone screen'], 'logo' => ['w' => 500, 'h' => 500, 'label' => 'Logo']];

    public function __construct(private readonly Workbench $workbench, private readonly Notifier $notifier) {}

    /**
     * Creates or updates a competition, with its hidden canvas.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Competition $c, array $data, User $by): Competition
    {
        return DB::transaction(function () use ($c, $data, $by): Competition {
            $c ??= new Competition(['created_by_user_id' => $by->id, 'status' => 'draft']);
            $c->fill(['title' => $data['title'], 'brief' => $data['brief'], 'engine' => $data['engine'], 'age_from' => $data['age_from'], 'age_to' => $data['age_to'],
                'grades' => $data['grades'] ?: null, 'opens_at' => $data['opens_at'], 'closes_at' => $data['closes_at'], 'judging_closes_at' => $data['judging_closes_at'],
                'prize' => $data['prize'], 'rules' => $data['rules'], 'rubric' => $data['rubric'], 'status' => $data['status'] ?? $c->status])->save();
            $scene = $data['engine'] === 'design' ? ['artboard' => self::ARTBOARDS[$data['artboard'] ?? 'poster']] : ['kind' => 'output'];
            $tests = $data['engine'] === 'design' ? [['key' => 'inside'], ['key' => 'contrast']] : [];
            $start = $data['engine'] === 'design' ? ['background' => '#ffffff', 'elements' => []] : ['code' => ''];
            $challenge = $c->challenge ?? new Challenge(['skill_level_id' => $this->level()->id, 'position' => 1, 'source' => 'hq']);
            $challenge->fill(['engine' => $data['engine'], 'title' => $c->title, 'brief' => $c->brief, 'scene' => $scene, 'parts' => [], 'tests' => $tests,
                'steps' => [['text' => ['en' => 'Make your entry. It saves as you go.', 'zu' => 'Yenza okungenayo kwakho. Kuyazigcina njengoba usebenza.'], 'hint' => ['en' => '', 'zu' => ''], 'check' => null],
                    ['text' => ['en' => 'Go back to the competition page and submit before it closes.', 'zu' => 'Buyela ekhasini lomncintiswano bese uthumela ngaphambi kokuthi luvalwe.'], 'hint' => ['en' => '', 'zu' => ''], 'check' => null]],
                'start' => $start, 'solution' => null, 'minutes' => 30, 'status' => 'published'])->save();
            $c->forceFill(['challenge_id' => $challenge->id])->save();
            activity('competitions')->causedBy($by)->performedOn($c)->event('competition_saved')->log('Competition saved');

            return $c->refresh();
        });
    }

    public function eligible(LearnerProfile $learner, Competition $c): bool
    {
        $age = $learner->age();

        return $c->status === 'live' && now()->between($c->opens_at, $c->closes_at) && $learner->world() !== AgeWorld::Little
            && $age >= $c->age_from && $age <= $c->age_to && ($c->grades === null || in_array((string) $learner->grade?->code, $c->grades, true));
    }

    /** May the learner open the competition's canvas (Workbench::available)? */
    public function canWork(LearnerProfile $learner, Challenge $challenge): bool
    {
        $c = Competition::query()->where('challenge_id', $challenge->id)->first();

        return $c !== null && $this->eligible($learner, $c);
    }

    /** @return list<array<string, mixed>> */
    public function forLearner(LearnerProfile $learner, string $lang): array
    {
        $mine = CompetitionEntry::query()->where('learner_profile_id', $learner->id)->get()->keyBy('competition_id');

        return Competition::query()->whereIn('status', ['live', 'published'])->orderByDesc('opens_at')->get()
            ->filter(fn (Competition $c): bool => $this->eligible($learner, $c) || $mine->has($c->id) || ($c->status === 'published' && $learner->world() !== AgeWorld::Little))
            ->map(fn (Competition $c): array => $this->view($c, $lang, $learner, $mine->get($c->id)))->values()->all();
    }

    /** @return array<string, mixed> */
    public function view(Competition $c, string $lang, ?LearnerProfile $learner = null, ?CompetitionEntry $entry = null): array
    {
        $pick = fn (array $t): string => (string) ($t[$lang] ?? $t['en'] ?? '');
        $c->loadMissing('challenge');

        return ['uuid' => $c->uuid, 'title' => $pick($c->title), 'brief' => $pick($c->brief), 'engine' => $c->engine, 'prize' => $pick($c->prize), 'rules' => $pick($c->rules),
            'opens_at' => $c->opens_at->toIso8601String(), 'closes_at' => $c->closes_at->toIso8601String(), 'age_from' => $c->age_from, 'age_to' => $c->age_to, 'grades' => $c->grades,
            'state' => $c->status === 'published' ? 'results' : (now()->lt($c->opens_at) ? 'soon' : (now()->lte($c->closes_at) ? 'open' : 'judging')),
            'rubric' => array_map(fn (array $r): array => ['key' => $r['key'], 'label' => $pick($r['label']), 'weight' => $r['weight']], $c->rubric),
            'challenge' => $c->challenge?->uuid, 'eligible' => $learner !== null && $this->eligible($learner, $c),
            'entry' => $entry !== null ? ['uuid' => $entry->uuid, 'status' => $entry->status, 'submitted_at' => $entry->submitted_at?->toIso8601String(), 'award' => $c->status === 'published' ? $entry->award : null] : null,
            'results' => $c->status === 'published' ? $this->publicResults($c) : null, 'sponsor' => app(Sponsors::class)->badge('competition', $c->id)];
    }

    /** Submits a copy of the learner's latest work on the canvas. Under 13 in the child's own session: the parent approves. */
    public function submit(LearnerProfile $learner, Competition $c, User $by, bool $byLearner): CompetitionEntry
    {
        if (! $this->eligible($learner, $c) || $c->challenge === null) {
            throw ValidationException::withMessages(['competition' => 'This competition is not open to you right now.']);
        }
        $attempt = ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->where('challenge_id', $c->challenge->id)->latest('updated_at')->first();
        $design = $attempt?->design;
        if (! is_array($design) || ($c->engine === 'design' ? ($design['elements'] ?? []) === [] : trim((string) ($design['code'] ?? '')) === '')) {
            throw ValidationException::withMessages(['entry' => 'Make your entry on the canvas first.']);
        }
        $check = $this->workbench->evaluate($c->challenge, $design);
        if (! $check['passed']) {
            $failed = array_filter((array) $check['checks'], fn ($c): bool => is_array($c) && ($c['passed'] ?? false) === false);
            throw ValidationException::withMessages(['entry' => 'Fix these first: '.implode(' ', array_map(fn (array $c): string => (string) ($c['message'] ?? ''), $failed))]);
        }
        $entry = CompetitionEntry::query()->firstOrNew(['competition_id' => $c->id, 'learner_profile_id' => $learner->id]);
        $entry->code ??= $this->code($c);
        $needsParent = $byLearner && $learner->age() < self::APPROVAL_AGE;
        $entry->fill(['design' => $design, 'status' => $needsParent ? 'awaiting_parent' : 'submitted', 'submitted_at' => $needsParent ? null : now()])->save();
        $title = (string) ($c->title['en'] ?? '');
        if ($needsParent) {
            $approval = app(Approvals::class)->request($learner, $by, 'competition', ['entry' => $entry->uuid, 'title' => $title]);
            $entry->forceFill(['approval_uuid' => $approval->uuid])->save();
        } elseif ($learner->guardian !== null) {
            $this->notifier->send($learner->guardian, 'competition', ['title' => "{$learner->first_name} entered “{$title}”", 'body' => 'Results are shared after judging. Only the first name and grade of winners are shown.', 'url' => "/parent/children/{$learner->uuid}"]);
        }

        return $entry->refresh();
    }

    /** The parent's answer to an under-13 submission (from Approvals). */
    public function parentDecided(string $entryUuid, bool $approve): void
    {
        $entry = CompetitionEntry::query()->where('uuid', $entryUuid)->first();
        if ($entry === null || $entry->status !== 'awaiting_parent') {
            return;
        }
        $open = now()->lte($entry->competition->closes_at);
        $entry->forceFill(['status' => $approve && $open ? 'submitted' : 'draft', 'submitted_at' => $approve && $open ? now() : null])->save();
    }

    public function withdraw(LearnerProfile $learner, Competition $c): void
    {
        if (now()->gt($c->closes_at)) {
            throw ValidationException::withMessages(['competition' => 'Entries can’t change after the closing date.']);
        }
        CompetitionEntry::query()->where('competition_id', $c->id)->where('learner_profile_id', $learner->id)->update(['status' => 'withdrawn', 'submitted_at' => null, 'updated_at' => now()]);
    }

    /** Adds a judge by email: an existing account gets the judge role; otherwise a judge account is created (they sign in with an email code). */
    public function addJudge(Competition $c, string $email, string $name, User $by): User
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();
        if ($user !== null && $user->hasAnyRole(Role::staffValues())) {
            throw ValidationException::withMessages(['email' => 'Lumora staff can’t judge; invite them with another email.']);
        }
        $user ??= User::query()->create(['name' => $name, 'email' => mb_strtolower(trim($email)), 'password' => Str::random(40), 'status' => 'active', 'email_verified_at' => now()]);
        $user->assignRole(Role::Judge->value);
        DB::table('competition_judges')->insertOrIgnore(['competition_id' => $c->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->notifier->send($user, 'competition', ['title' => 'You’re a judge for “'.($c->title['en'] ?? '').'”', 'body' => 'Sign in to Lumora with this email after '.$c->closes_at->setTimezone('Africa/Johannesburg')->format('j M Y').' to score the entries.', 'url' => '/judge']);
        activity('competitions')->causedBy($by)->performedOn($c)->withProperties(['judge' => $user->id])->event('judge_added')->log('Judge added');

        return $user;
    }

    /**
     * Entries this judge must score: each submitted entry goes to the next 2 judges in rotation who have not declared a conflict.
     *
     * @return Collection<int, CompetitionEntry>
     */
    public function assigned(Competition $c, User $judge): Collection
    {
        $judges = DB::table('competition_judges')->where('competition_id', $c->id)->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
        if (! in_array($judge->id, $judges, true)) {
            return new Collection;
        }
        $conflicts = DB::table('judge_scores')->join('competition_entries', 'competition_entries.id', '=', 'judge_scores.competition_entry_id')
            ->where('competition_entries.competition_id', $c->id)->where('judge_scores.conflict', true)->get(['judge_scores.competition_entry_id', 'judge_scores.user_id'])
            ->groupBy('competition_entry_id')->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($v): int => (int) $v)->all());

        return CompetitionEntry::query()->where('competition_id', $c->id)->where('status', 'submitted')->orderBy('id')->get()
            ->filter(function (CompetitionEntry $e, int $i) use ($judges, $judge, $conflicts): bool {
                $skip = $conflicts->get($e->id, []);
                $picked = [];
                for ($k = 0; $k < count($judges) && count($picked) < self::JUDGES_PER_ENTRY; $k++) {
                    $j = $judges[($i + $k) % count($judges)];
                    if (! in_array($j, $skip, true)) {
                        $picked[] = $j;
                    }
                }

                return in_array($judge->id, $picked, true);
            })->values();
    }

    public function judgingOpen(Competition $c): bool
    {
        return $c->status === 'live' && now()->gt($c->closes_at) && now()->lte($c->judging_closes_at);
    }

    /** @param array<string, int> $scores */
    public function score(CompetitionEntry $entry, User $judge, array $scores, ?string $comment, bool $conflict): void
    {
        $c = $entry->competition;
        if (! $this->judgingOpen($c)) {
            throw ValidationException::withMessages(['score' => 'Judging is not open for this competition.']);
        }
        if (! $this->assigned($c, $judge)->contains('id', $entry->id)) {
            abort(404);
        }
        $clean = [];
        if (! $conflict) {
            foreach ($c->rubric as $r) {
                $v = (int) ($scores[$r['key']] ?? 0);
                if ($v < 1 || $v > 5) {
                    throw ValidationException::withMessages(['scores' => 'Score every criterion from 1 to 5.']);
                }
                $clean[$r['key']] = $v;
            }
        }
        DB::table('judge_scores')->updateOrInsert(['competition_entry_id' => $entry->id, 'user_id' => $judge->id], [
            'scores' => $conflict ? null : json_encode($clean), 'comment' => $comment !== null ? mb_substr(trim($comment), 0, 600) : null, 'conflict' => $conflict,
            'submitted_at' => now(), 'updated_at' => now(), 'created_at' => now(),
        ]);
    }

    /**
     * HQ: every entry with its average score (0–100), judges and a flag when judges disagree by more than 25 points.
     *
     * @return list<array<string, mixed>>
     */
    public function results(Competition $c): array
    {
        $weights = collect($c->rubric)->pluck('weight', 'key')->map(fn ($w): int => max(1, (int) $w));
        $rows = CompetitionEntry::query()->with('learner.grade')->where('competition_id', $c->id)->where('status', 'submitted')->get()->map(function (CompetitionEntry $e) use ($weights): array {
            $marks = DB::table('judge_scores')->where('competition_entry_id', $e->id)->where('conflict', false)->whereNotNull('submitted_at')->pluck('scores')
                ->map(function ($s) use ($weights): float {
                    $sc = (array) json_decode((string) $s, true);
                    $sum = 0;
                    foreach ($weights as $k => $w) {
                        $sum += ((int) ($sc[$k] ?? 0)) * $w;
                    }

                    return round($sum / ($weights->sum() * 5) * 100, 1);
                });

            return ['uuid' => $e->uuid, 'code' => $e->code, 'first_name' => $e->learner->first_name, 'grade' => (string) $e->learner->grade?->code, 'judges' => $marks->count(),
                'score' => $marks->isEmpty() ? null : round((float) $marks->avg(), 1), 'spread' => $marks->count() > 1 && ($marks->max() - $marks->min()) > 25, 'award' => $e->award];
        })->sortByDesc(fn (array $r): float => $r['score'] ?? -1)->values();

        return $rows->map(fn (array $r, int $i): array => $r + ['rank' => $r['score'] !== null ? $i + 1 : null])->all();
    }

    /**
     * Publishes results with the awards HQ chose; entrants and parents are told.
     *
     * @param  array<string, string|null>  $awards  entry uuid => winner|runner_up|third|mention|null
     */
    public function publish(Competition $c, array $awards, User $by): void
    {
        if (now()->lte($c->closes_at)) {
            throw ValidationException::withMessages(['publish' => 'Results can be published after the closing date.']);
        }
        $results = collect($this->results($c))->keyBy('uuid');
        DB::transaction(function () use ($c, $awards, $results): void {
            foreach (CompetitionEntry::query()->where('competition_id', $c->id)->where('status', 'submitted')->get() as $e) {
                $award = $awards[$e->uuid] ?? null;
                $e->forceFill(['award' => in_array($award, ['winner', 'runner_up', 'third', 'mention'], true) ? $award : null, 'score' => $results[$e->uuid]['score'] ?? null, 'rank' => $results[$e->uuid]['rank'] ?? null])->save();
            }
            $c->forceFill(['status' => 'published', 'results_published_at' => now()])->save();
        });
        $title = (string) ($c->title['en'] ?? '');
        foreach (CompetitionEntry::query()->with('learner.guardian')->where('competition_id', $c->id)->where('status', 'submitted')->get() as $e) {
            $won = $e->award !== null;
            $this->notifier->send($e->learner, 'competition', ['title' => $won ? "You’re in the results of “{$title}”!" : "Results of “{$title}” are out", 'body' => $won ? 'Well done! See the results and the prize details.' : 'Thank you for entering. See who won and enter the next one.', 'url' => '/learn/competitions']);
            if ($e->learner->guardian !== null) {
                $this->notifier->send($e->learner->guardian, 'competition', ['title' => $won ? "{$e->learner->first_name} is in the results of “{$title}”" : "Results of “{$title}” are out", 'body' => $won ? 'Lumora will contact you about the prize: '.((string) ($c->prize['en'] ?? '')) : 'Thank you for letting them enter.', 'url' => "/parent/children/{$e->learner->uuid}"]);
            }
        }
        activity('competitions')->causedBy($by)->performedOn($c)->event('results_published')->log('Competition results published');
    }

    /** @return list<array{award: string, first_name: string, grade: string}> */
    public function publicResults(Competition $c): array
    {
        $order = ['winner' => 1, 'runner_up' => 2, 'third' => 3, 'mention' => 4];

        return CompetitionEntry::query()->with('learner.grade')->where('competition_id', $c->id)->whereNotNull('award')->get()
            ->sortBy(fn (CompetitionEntry $e): int => $order[$e->award] ?? 9)
            ->map(fn (CompetitionEntry $e): array => ['award' => (string) $e->award, 'first_name' => $e->learner->first_name, 'grade' => (string) $e->learner->grade?->code])->values()->all();
    }

    private function code(Competition $c): string
    {
        do {
            $code = 'E-'.random_int(1000, 9999);
        } while (CompetitionEntry::query()->where('competition_id', $c->id)->where('code', $code)->exists());

        return $code;
    }

    private function level(): SkillLevel
    {
        $skill = Skill::query()->firstOrCreate(['key' => 'competitions'], ['name' => ['en' => 'Competitions', 'zu' => 'Imincintiswano'], 'description' => ['en' => 'Competition canvases', 'zu' => 'Amakhanvasi emincintiswano'],
            'icon' => '🏆', 'colour' => '#F4B740', 'areas' => ['creating' => 0.5, 'thinking' => 0.5], 'age_from' => 8, 'age_to' => 18, 'status' => 'hidden', 'sort' => 99, 'source' => 'hq']);

        return SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => 1], ['name' => ['en' => 'Competitions', 'zu' => 'Imincintiswano']]);
    }
}
