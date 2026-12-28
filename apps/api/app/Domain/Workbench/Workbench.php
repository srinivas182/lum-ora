<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

use App\Domain\Badges\Badges;
use App\Domain\Competitions\Competitions;
use App\Domain\Strengths\StrengthMap;
use App\Domain\Workbench\Code\CodeEngine;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ChallengeEvidence;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use App\Models\Skill;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The learner side of the Skills Workbench (Sprint 9A, spec §4.2).
 *
 * - Skills for the learner's age, with levels and challenges in order: the
 *   first is open, each next one opens when the one before is passed.
 * - Attempts keep the learner's design; "test" always re-runs the tests on
 *   the server (S9-1), so a pass cannot be faked.
 * - The first pass adds ability evidence to the skill's areas (source
 *   `challenge`), a portfolio item, and opens the next challenge (S9-6).
 */
final class Workbench
{
    public function __construct(private readonly WorkbenchEngine $engine, private readonly LabEngine $labs, private readonly MakeAndShow $make, private readonly StrengthMap $map, private readonly CodeEngine $code) {}

    /** @return list<array<string, mixed>> */
    public function skills(LearnerProfile $learner, string $lang): array
    {
        $age = $learner->age();
        $out = [];
        foreach (Skill::query()->where('status', 'published')->where('age_from', '<=', $age)->where('age_to', '>=', $age)->orderBy('sort')->with('levels.challenges')->get() as $skill) {
            $order = $this->ordered($skill);
            $passed = $this->passedIds($learner, $order->pluck('id')->all());
            $levels = [];
            foreach ($skill->levels as $level) {
                $items = [];
                foreach ($level->challenges->where('status', 'published') as $c) {
                    $items[] = ['uuid' => $c->uuid, 'title' => $this->pick($c->title, $lang), 'minutes' => $c->minutes, 'state' => $this->state($c, $order, $passed)];
                }
                if ($items !== []) {
                    $levels[] = ['number' => $level->number, 'name' => $this->pick($level->name, $lang), 'challenges' => $items];
                }
            }
            if ($levels === []) {
                continue;
            }
            $out[] = ['key' => $skill->key, 'name' => $this->pick($skill->name, $lang), 'description' => $this->pick($skill->description, $lang), 'icon' => $skill->icon, 'colour' => $skill->colour,
                'passed' => count($passed), 'total' => $order->count(), 'levels' => $levels];
        }

        return $out;
    }

    public function available(LearnerProfile $learner, Challenge $challenge): bool
    {
        $skill = $challenge->level->skill;
        if ($skill->key === 'competitions') { // Sprint 19C: a competition's canvas, open to eligible learners while it runs
            return $challenge->status === 'published' && app(Competitions::class)->canWork($learner, $challenge);
        }
        $age = $learner->age();
        if ($challenge->status !== 'published' || $skill->status !== 'published' || $age < $skill->age_from || $age > $skill->age_to) {
            return false;
        }
        $order = $this->ordered($skill);

        return $this->state($challenge, $order, $this->passedIds($learner, $order->pluck('id')->all())) !== 'locked';
    }

    /** @return array<string, mixed> */
    public function show(LearnerProfile $learner, Challenge $challenge, string $lang): array
    {
        $level = $challenge->level;
        $skill = $level->skill;
        $last = ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->where('challenge_id', $challenge->id)->latest('updated_at')->first();
        $order = $this->ordered($skill);
        $passed = $this->passedIds($learner, $order->pluck('id')->all());

        return [
            'uuid' => $challenge->uuid, 'engine' => $challenge->engine, 'title' => $this->pick($challenge->title, $lang), 'brief' => $this->pick($challenge->brief, $lang), 'minutes' => $challenge->minutes,
            'skill' => ['key' => $skill->key, 'name' => $this->pick($skill->name, $lang), 'icon' => $skill->icon, 'colour' => $skill->colour], 'level' => ['number' => $level->number, 'name' => $this->pick($level->name, $lang)],
            'scene' => $challenge->scene, 'parts' => $challenge->parts, 'tests' => $this->learnerTests($challenge, $lang),
            'steps' => array_map(fn (array $s): array => ['text' => $this->pick((array) ($s['text'] ?? []), $lang), 'hint' => $this->pick((array) ($s['hint'] ?? []), $lang), 'check' => $s['check'] ?? null], $challenge->steps),
            'start' => $this->blank($challenge),
            'attempt' => $last === null ? null : ['uuid' => $last->uuid, 'design' => $last->version === $challenge->version ? $last->design : $this->blank($challenge), 'result' => $last->result, 'passed' => $last->passed_at !== null],
            'passed' => in_array($challenge->id, $passed, true),
            'next' => $this->next($challenge, $order, $passed),
            // Sprint 10B: the learner's own Make & show evidence with its check status.
            'evidence' => $challenge->engine === 'make' && $last !== null ? $this->evidence($learner, $last, $lang) : [],
            // Sprint 23A: whether Lum can give venture feedback now (hidden when no AI provider is set up).
            'coach' => $challenge->engine === 'venture' ? app(VentureCoach::class)->unavailable($learner) : null,
        ];
    }

    public function start(LearnerProfile $learner, Challenge $challenge): ChallengeAttempt
    {
        $open = ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->where('challenge_id', $challenge->id)->where('version', $challenge->version)->whereNull('passed_at')->latest('id')->first();

        return $open ?? ChallengeAttempt::create(['learner_profile_id' => $learner->id, 'challenge_id' => $challenge->id, 'version' => $challenge->version, 'design' => $this->blank($challenge)]);
    }

    /** @param  array<array-key, mixed>  $design */
    public function save(ChallengeAttempt $attempt, array $design): void
    {
        $attempt->forceFill(['design' => $design])->save();
    }

    /**
     * Runs the challenge's tests on the server and records the result.
     *
     * @param  array<array-key, mixed>  $design
     * @return array{result: array<string, mixed>, passed: bool, first_pass: bool, celebrate: list<array<string, mixed>>, next: ?string}
     */
    public function test(LearnerProfile $learner, ChallengeAttempt $attempt, array $design): array
    {
        $challenge = $attempt->challenge;
        $result = $this->evaluate($challenge, $design, $attempt);
        $firstPass = false;
        $celebrate = [];
        DB::transaction(function () use ($attempt, $design, $result, $learner, $challenge, &$firstPass, &$celebrate): void {
            $alreadyPassed = ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->where('challenge_id', $challenge->id)->whereNotNull('passed_at')->exists();
            $attempt->forceFill(['design' => $design, 'result' => $result, 'tests_run' => $attempt->tests_run + 1, 'passed_at' => $result['passed'] ? ($attempt->passed_at ?? now()) : $attempt->passed_at])->save();
            if ($result['passed'] && ! $alreadyPassed) {
                $firstPass = true;
                $this->reward($learner, $challenge, $attempt, $result);
                // Sprint 10C: badges (and the avatar items they unlock) for this step, celebrated straight away.
                $celebrate = app(Badges::class)->afterWorkbench($learner);
            }
        });
        $order = $this->ordered($challenge->level->skill);

        return ['result' => $result, 'passed' => $result['passed'], 'first_pass' => $firstPass, 'celebrate' => $celebrate, 'next' => $result['passed'] ? $this->next($challenge, $order, $this->passedIds($learner, $order->pluck('id')->all())) : null];
    }

    public function hint(ChallengeAttempt $attempt): void
    {
        $attempt->forceFill(['hints_used' => min(255, $attempt->hints_used + 1)])->save();
    }

    /**
     * Runs the right engine on the server (S9-1, S10-1).
     *
     * @param  array<array-key, mixed>  $design
     * @return array<string, mixed>
     */
    public function evaluate(Challenge $challenge, array $design, ?ChallengeAttempt $attempt = null): array
    {
        return match ($challenge->engine) {
            'lab' => $this->labs->check($challenge->scene, $design, $challenge->tests),
            // Sprint 19A: the code lab marks the program on the server, as it ran in the browser or app.
            // Sprint 19B: design principles, checked on the server as on the device.
            'design' => app(DesignEngine::class)->check($challenge->scene, $design, $challenge->tests),
            'code' => (fn (array $r): array => ['passed' => $r['passed'], 'checks' => $r['checks'], 'stats' => $r['stats'] + ['code' => mb_substr((string) ($design['code'] ?? ''), 0, 20000)]])($this->code->check($challenge->scene, (string) ($design['code'] ?? ''), $challenge->tests)),
            'make' => $attempt !== null ? $this->make->evaluate($challenge, $attempt, $design) : ['passed' => true, 'checks' => [], 'stats' => []],
            // Sprint 23A: the venture plan, checked on the server as on the device.
            'venture' => app(VentureEngine::class)->check($challenge->scene, $design, $challenge->tests),
            default => $this->engine->run($challenge->scene, array_values(array_filter($design, 'is_array')), $challenge->tests, $challenge->parts),
        };
    }

    /** @return array<array-key, mixed> */
    public function blank(Challenge $challenge): array
    {
        return match ($challenge->engine) {
            'lab' => ['trials' => [], 'answer' => null],
            'code' => ['code' => (string) ($challenge->start['code'] ?? '')],
            'design' => $challenge->start ?? ['background' => '#ffffff', 'elements' => []],
            'make' => ['evidence' => [], 'reflection' => ''],
            'venture' => app(VentureEngine::class)->clean($challenge->start ?? VentureEngine::blank()),
            default => $challenge->start ?? [],
        };
    }

    /**
     * Tests as the learner sees them: a lab's question and options in their
     * language, never the correct answer.
     *
     * @return list<array<string, mixed>>
     */
    private function learnerTests(Challenge $challenge, string $lang): array
    {
        $out = [];
        foreach ($challenge->tests as $t) {
            if (($t['key'] ?? '') === 'answer') {
                $out[] = ['key' => 'answer', 'question' => $this->pick((array) ($t['question'] ?? []), $lang), 'options' => array_map(fn ($o): string => $this->pick((array) $o, $lang), (array) ($t['options'] ?? []))];
            } else {
                $out[] = $t;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function evidence(LearnerProfile $learner, ChallengeAttempt $attempt, string $lang): array
    {
        return ChallengeEvidence::query()->where('challenge_attempt_id', $attempt->id)->orderBy('id')->get()->map(fn (ChallengeEvidence $e): array => [
            'uuid' => $e->uuid, 'kind' => $e->kind, 'status' => $e->status, 'reason' => $e->reason === null ? null : ($e->reason[$lang] ?? $e->reason['en'] ?? null),
            'url' => "/api/v1/learners/{$learner->uuid}/evidence/{$e->uuid}", 'poster' => $e->poster_path !== null ? "/api/v1/learners/{$learner->uuid}/evidence/{$e->uuid}?poster=1" : null,
            'duration' => $e->duration !== null ? (float) $e->duration : null, 'transcript' => $e->transcript,
        ])->values()->all();
    }

    /** @param  array<string, mixed>  $result */
    private function reward(LearnerProfile $learner, Challenge $challenge, ChallengeAttempt $attempt, array $result): void
    {
        $skill = $challenge->level->skill;
        $title = (string) ($challenge->title['en'] ?? '');
        foreach ($skill->areas as $area => $weight) {
            $this->map->record($learner, (string) $area, 'ability', 1.0, 'challenge', 'challenge:'.$challenge->id, "You built “{$title}”", (float) $weight);
        }
        PortfolioItem::query()->updateOrCreate(
            ['learner_profile_id' => $learner->id, 'kind' => 'challenge', 'ref' => $challenge->uuid],
            ['title' => $challenge->title, 'summary' => ['en' => "{$skill->name['en']} · {$challenge->level->name['en']}", 'zu' => ($skill->name['zu'] ?? $skill->name['en']).' · '.($challenge->level->name['zu'] ?? $challenge->level->name['en'])],
                'snapshot' => ['scene' => $challenge->scene, 'design' => $attempt->design, 'stats' => $result['stats'] ?? null]],
        );
        activity('workbench')->performedOn($learner)->withProperties(['challenge' => $challenge->uuid, 'tests_run' => $attempt->tests_run, 'hints' => $attempt->hints_used])->event('challenge_passed')->log('Workbench challenge passed');
    }

    /** @return Collection<int, Challenge> */
    private function ordered(Skill $skill): Collection
    {
        return Challenge::query()->join('skill_levels', 'skill_levels.id', '=', 'challenges.skill_level_id')->where('skill_levels.skill_id', $skill->id)->where('challenges.status', 'published')
            ->orderBy('skill_levels.number')->orderBy('challenges.position')->orderBy('challenges.id')->get(['challenges.*']);
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function passedIds(LearnerProfile $learner, array $ids): array
    {
        return ChallengeAttempt::query()->where('learner_profile_id', $learner->id)->whereIn('challenge_id', $ids)->whereNotNull('passed_at')->distinct()->pluck('challenge_id')->map(fn ($v): int => (int) $v)->values()->all();
    }

    /**
     * @param  Collection<int, Challenge>  $order
     * @param  list<int>  $passed
     */
    private function state(Challenge $c, Collection $order, array $passed): string
    {
        if (in_array($c->id, $passed, true)) {
            return 'passed';
        }
        $index = $order->search(fn (Challenge $x): bool => $x->id === $c->id);
        if ($index === 0) {
            return 'open';
        }
        $before = $index === false ? null : $order->get($index - 1);

        return $before !== null && in_array($before->id, $passed, true) ? 'open' : 'locked';
    }

    /**
     * @param  Collection<int, Challenge>  $order
     * @param  list<int>  $passed
     */
    private function next(Challenge $c, Collection $order, array $passed): ?string
    {
        $index = $order->search(fn (Challenge $x): bool => $x->id === $c->id);
        $next = $index === false ? null : $order->get($index + 1);

        return $next !== null && in_array($c->id, $passed, true) ? $next->uuid : null;
    }

    /** @param  array<string, mixed>  $v */
    private function pick(array $v, string $lang): string
    {
        return (string) ($v[$lang] ?? $v['en'] ?? '');
    }
}
