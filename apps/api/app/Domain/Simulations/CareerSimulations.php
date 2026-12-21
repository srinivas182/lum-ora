<?php

declare(strict_types=1);

namespace App\Domain\Simulations;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Avatar\AvatarService;
use App\Domain\Content\Moderation;
use App\Domain\Lum\SafeguardingAlert;
use App\Domain\Lum\Safety;
use App\Domain\Progress\LearningDays;
use App\Models\AvatarItem;
use App\Models\Career;
use App\Models\CareerSimulation;
use App\Models\LearnerProfile;
use App\Models\SimulationRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Career simulations (Sprint 13B, S13-3 to S13-5).
 *
 * A simulation is a day in the job as scenes: Lumi narrates, the learner
 * makes decisions (with feedback, never a score), talks by voice or text to an
 * AI character with a fixed persona and goal, and reflects at the end. The
 * avatar wears the career's outfit throughout; finishing earns it.
 *
 * Role-play is held to the Lum AI safety rules: at-risk messages get the
 * caring reply and a safeguarding alert, unkind or unsafe text is blocked,
 * replies are checked before they are shown, and every flagged run goes to
 * HQ → Safety. Without an AI provider the character uses its scripted lines.
 */
final class CareerSimulations
{
    public const KINDS = ['narrate', 'decide', 'roleplay', 'reflect'];

    public const REPLY_CAP = 600;

    private const GOAL = '[GOAL]';

    public function __construct(
        private readonly AiGateway $ai,
        private readonly Moderation $moderation,
        private readonly Safety $safety,
        private readonly SafeguardingAlert $alert,
        private readonly AvatarService $avatars,
        private readonly LearningDays $days,
    ) {}

    public function availableTo(CareerSimulation $sim, LearnerProfile $learner): bool
    {
        return $sim->status === 'published' && in_array($learner->world()->value, $sim->worlds, true);
    }

    /**
     * Published simulations for the learner's world.
     *
     * @return list<array<string, mixed>>
     */
    public function list(LearnerProfile $learner, string $lang): array
    {
        $done = SimulationRun::query()->where('learner_profile_id', $learner->id)->whereNotNull('finished_at')->distinct()->pluck('career_simulation_id')->all();

        return CareerSimulation::query()->where('status', 'published')->orderBy('sort')->get()
            ->filter(fn (CareerSimulation $s): bool => $this->availableTo($s, $learner))
            ->map(fn (CareerSimulation $s): array => $this->card($s, $lang, in_array($s->id, $done, true)))->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function forCareer(Career $career, LearnerProfile $learner, string $lang): ?array
    {
        $sim = CareerSimulation::query()->where('career_id', $career->id)->where('status', 'published')->orderBy('sort')->get()->first(fn (CareerSimulation $s): bool => $this->availableTo($s, $learner));
        if ($sim === null) {
            return null;
        }
        $done = SimulationRun::query()->where('learner_profile_id', $learner->id)->where('career_simulation_id', $sim->id)->whereNotNull('finished_at')->exists();

        return $this->card($sim, $lang, $done);
    }

    /**
     * The simulation as the learner sees it: no personas, goals or scripted
     * lines (those stay on the server), and the avatar wearing the outfit.
     *
     * @return array<string, mixed>
     */
    public function show(CareerSimulation $sim, LearnerProfile $learner, string $lang): array
    {
        $scenes = array_map(function (array $s) use ($lang): array {
            $out = ['kind' => $s['kind'], 'place' => $this->pick($s['place'] ?? null, $lang), 'text' => $this->pick($s['text'] ?? null, $lang)];
            if ($s['kind'] === 'decide') {
                $out['options'] = array_map(fn (array $o): string => $this->pick($o['text'], $lang), $s['options']);
            }
            if ($s['kind'] === 'roleplay') {
                $out['character'] = ['name' => $s['character']['name'], 'role' => $this->pick($s['character']['role'], $lang), 'icon' => $s['character']['icon']];
                $out['opening'] = $this->pick($s['opening'], $lang);
                $out['turns'] = (int) ($s['turns'] ?? 4);
            }

            return $out;
        }, $sim->scenes);

        return $this->card($sim, $lang, false) + [
            'scenes' => $scenes,
            'avatar' => array_merge($this->avatars->choice($learner), $sim->outfit),
            'outfit_items' => AvatarItem::query()->whereIn('key', array_values($sim->outfit))->orderBy('sort')->get(['key', 'name'])->map(fn (AvatarItem $i): array => ['key' => $i->key, 'name' => $i->name])->values()->all(),
        ];
    }

    /** Resumes the learner's unfinished run, or starts a new one. */
    public function start(CareerSimulation $sim, LearnerProfile $learner): SimulationRun
    {
        $run = SimulationRun::query()->where('learner_profile_id', $learner->id)->where('career_simulation_id', $sim->id)->whereNull('finished_at')->latest('id')->first();
        if ($run !== null) {
            return $run;
        }
        $run = new SimulationRun;
        $run->forceFill(['learner_profile_id' => $learner->id, 'career_simulation_id' => $sim->id, 'scene' => 0, 'choices' => [], 'turns' => []])->save();
        activity('learning')->performedOn($learner)->withProperties(['simulation' => $sim->key])->event('simulation_started')->log('Career simulation started');

        return $run;
    }

    /** @return array<string, mixed> */
    public function runView(SimulationRun $run): array
    {
        return ['uuid' => $run->uuid, 'scene' => $run->scene, 'choices' => (object) ($run->choices ?? []), 'turns' => (object) ($run->turns ?? []), 'finished' => $run->finished_at !== null];
    }

    public function moveTo(SimulationRun $run, int $scene): void
    {
        $count = count($run->simulation->scenes);
        $this->assertScene($run, $scene, null);
        $run->forceFill(['scene' => min(max($run->scene, $scene), $count - 1)])->save();
    }

    /**
     * Records a decision and returns its feedback. There is no score: every
     * option teaches something, and the learner can change their mind.
     *
     * @return array{feedback: string, best: bool}
     */
    public function choose(SimulationRun $run, int $scene, int $option, string $lang): array
    {
        $s = $this->assertScene($run, $scene, 'decide');
        $o = $s['options'][$option] ?? throw ValidationException::withMessages(['option' => 'Choose one of the options.']);
        $run->forceFill(['choices' => array_replace((array) $run->choices, [$scene => $option]), 'scene' => max($run->scene, $scene)])->save();

        return ['feedback' => $this->pick($o['feedback'], $lang), 'best' => (bool) ($o['best'] ?? false)];
    }

    /**
     * One learner turn in a role-play scene, and the character's reply.
     *
     * @return array{reply: string, goal_met: bool, turns_left: int, done: bool, blocked: bool, helplines: bool}
     */
    public function say(SimulationRun $run, int $scene, string $text, string $lang): array
    {
        $s = $this->assertScene($run, $scene, 'roleplay');
        $learner = $run->learner;
        $text = trim(mb_substr($text, 0, 500));
        $turns = (array) $run->turns;
        $history = $turns[$scene] ?? [];
        $max = (int) ($s['turns'] ?? 4);
        $said = count(array_filter($history, fn (array $t): bool => $t['who'] === 'learner'));
        if ($said >= $max || collect($history)->contains(fn (array $t): bool => (bool) ($t['goal'] ?? false))) {
            throw ValidationException::withMessages(['text' => 'This conversation is finished. Carry on to the next part of your day.']);
        }
        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'Say or type something first.']);
        }

        $blocked = false;
        $helplines = false;
        $goal = false;
        if ($this->safety->atRisk($text)) {
            $reply = $this->safety->caringReply();
            $helplines = true;
            $run->forceFill(['flagged' => true])->save();
            $this->alert->send($learner);
        } elseif (! $this->moderation->check($text)['pass']) {
            $reply = 'Let’s keep our chat kind and about the job. What would you say to '.$s['character']['name'].'?';
            $blocked = true;
            $run->forceFill(['flagged' => true])->save();
            $text = '[removed]';
        } else {
            [$reply, $goal] = $this->reply($s, $history, $text, $said, $learner, $lang);
        }

        $history[] = ['who' => 'learner', 'text' => $text, 'at' => now()->toIso8601String()];
        $history[] = ['who' => 'character', 'text' => $reply, 'at' => now()->toIso8601String()] + ($goal ? ['goal' => true] : []) + ($helplines ? ['helplines' => true] : []);
        $turns[$scene] = $history;
        $run->forceFill(['turns' => $turns, 'scene' => max($run->scene, $scene)])->save();
        $left = $max - $said - 1;

        return ['reply' => $reply, 'goal_met' => $goal, 'turns_left' => max(0, $left), 'done' => $goal || $left <= 0, 'blocked' => $blocked, 'helplines' => $helplines];
    }

    /**
     * Finishes the run with the learner's reflection and earns the outfit.
     *
     * @return array{earned: list<array{key: string, name: string}>}
     */
    public function finish(SimulationRun $run, string $reflection): array
    {
        $reflection = trim(mb_substr($reflection, 0, 1000));
        if ($reflection !== '' && ($this->safety->atRisk($reflection) || ! $this->moderation->check($reflection)['pass'])) {
            if ($this->safety->atRisk($reflection)) {
                $run->forceFill(['flagged' => true])->save();
                $this->alert->send($run->learner);
            }
            throw ValidationException::withMessages(['reflection' => 'Please write about your day in the job, kindly.']);
        }
        if ($run->finished_at !== null) {
            return ['earned' => []];
        }
        $sim = $run->simulation;
        $earned = [];
        DB::transaction(function () use ($run, $reflection, $sim, &$earned): void {
            $run->forceFill(['reflection' => $reflection ?: null, 'finished_at' => now(), 'scene' => count($sim->scenes) - 1])->save();
            foreach (AvatarItem::query()->whereIn('key', array_values($sim->outfit))->where('active', true)->orderBy('sort')->get() as $item) {
                if ($this->avatars->grant($run->learner, $item, null, "Career simulation: {$sim->key}", 'milestone')) {
                    $earned[] = ['key' => $item->key, 'name' => $item->name];
                }
            }
        });
        $this->days->completed($run->learner_profile_id);
        activity('learning')->performedOn($run->learner)->withProperties(['simulation' => $sim->key, 'earned' => array_column($earned, 'key')])->event('simulation_finished')->log('Career simulation finished');

        return ['earned' => $earned];
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  list<array<string, mixed>>  $history
     * @return array{0: string, 1: bool}
     */
    private function reply(array $s, array $history, string $text, int $said, LearnerProfile $learner, string $lang): array
    {
        $scripted = (array) ($s['scripted'] ?? []);
        $fallback = $this->pick($scripted[min($said, max(0, count($scripted) - 1))] ?? null, $lang) ?: 'Thank you. Let’s carry on with the day.';
        $fallbackGoal = $said >= count($scripted) - 1;
        $messages = [['role' => 'assistant', 'content' => $this->pick($s['opening'], $lang)]];
        foreach ($history as $t) {
            $messages[] = ['role' => $t['who'] === 'learner' ? 'user' : 'assistant', 'content' => (string) $t['text']];
        }
        $messages[] = ['role' => 'user', 'content' => $text];
        // The provider expects the conversation to start with the user.
        array_unshift($messages, ['role' => 'user', 'content' => '(The scene begins.)']);
        try {
            $raw = trim($this->ai->complete(new AiRequest('tutor_career_sim', $this->system($s, $learner, $lang, $said + 1 >= (int) ($s['turns'] ?? 4)), $messages, maxTokens: 300, learnerId: $learner->id))->text);
        } catch (AiException) {
            return [$fallback, $fallbackGoal];
        }
        $goal = str_contains($raw, self::GOAL);
        $reply = trim(mb_substr(str_replace(self::GOAL, '', $raw), 0, self::REPLY_CAP));
        if ($reply === '' || ! $this->moderation->check($reply)['pass']) {
            return [$fallback, $fallbackGoal];
        }

        return [$reply, $goal];
    }

    /** @param  array<string, mixed>  $s */
    private function system(array $s, LearnerProfile $learner, string $lang, bool $last): string
    {
        $language = $lang === 'zu' ? 'isiZulu (simple, everyday words; keep technical words in English with a short isiZulu explanation)' : 'South African English';

        return implode("\n", [
            "You are role-playing {$s['character']['name']}, the {$this->pick($s['character']['role'], 'en')}, in a Lumora career simulation for a South African learner aged {$learner->age()}. The learner is playing the professional.",
            "Who you are: {$s['persona']}",
            "What the learner should achieve in this conversation: {$s['goal']}",
            'Rules:',
            '- Stay in character and in this scene. Reply in 1 to 3 short sentences, in '.$language.'.',
            '- React to what the learner actually says. Push back a little, kindly, if their reasons are unclear; agree once they give a good reason and a plan.',
            '- Never ask for personal details (names, school, address, phone numbers, photos). No romance, violence, alcohol or other adult topics.',
            '- If the learner goes off topic, gently bring them back to the job.',
            '- If someone may be at risk, tell them to talk to a trusted adult.',
            '- When the learner has achieved the goal, close the conversation warmly and end your reply with '.self::GOAL.'.',
            $last ? '- This is the last turn: close the conversation warmly whatever happens, and say what you will do next.' : '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function assertScene(SimulationRun $run, int $scene, ?string $kind): array
    {
        abort_if($run->finished_at !== null && $kind !== null, 422, 'This simulation is finished.');
        $s = $run->simulation->scenes[$scene] ?? null;
        if ($s === null || ($kind !== null && $s['kind'] !== $kind)) {
            throw ValidationException::withMessages(['scene' => 'That part of the day does not exist.']);
        }

        return $s;
    }

    /** @return array<string, mixed> */
    private function card(CareerSimulation $s, string $lang, bool $done): array
    {
        return ['key' => $s->key, 'title' => $this->pick($s->title, $lang), 'summary' => $this->pick($s->summary, $lang), 'minutes' => $s->minutes, 'career' => $s->career?->slug, 'finished' => $done, 'outfit' => $s->outfit];
    }

    /** @param  array<string, string>|null  $v */
    private function pick(?array $v, string $lang): string
    {
        return (string) ($v[$lang] ?? $v['en'] ?? '');
    }
}
