<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Domain\Platform\PlatformSettings;
use App\Jobs\IllustrateDiscoveryActivity;
use App\Models\DiscoveryActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Writes discovery activities automatically (Sprint 7B, S7-5):
 *
 * 1. The content model writes a whole activity in English and isiZulu for a
 *    world, a focus area and the setting the world has least of.
 * 2. Its shape is validated (DiscoveryBody).
 * 3. Moderation checks every word.
 * 4. A second model (a different provider when one is connected) checks
 *    that each answer's strength signals make sense, that it suits the age
 *    and is free of stereotypes, and that the isiZulu says the same thing.
 * 5. Passing activities are published and illustrated; failing ones are kept
 *    as "rejected" with the reasons, for HQ to look at.
 */
final class DiscoveryGenerator
{
    private const KINDS = ['little' => ['picture_choice', 'play'], 'rising' => ['scenario', 'ability'], 'future' => ['scenario', 'ability', 'day_in']];

    private const ITEMS = ['little' => '3 to 4', 'rising' => '4 to 6', 'future' => '5 to 7'];

    private const MINUTES = ['little' => 2, 'rising' => 5, 'future' => 7];

    public function __construct(private readonly AiGateway $ai, private readonly DiscoveryBody $body, private readonly Moderation $moderation, private readonly PlatformSettings $settings) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    public function generate(string $world, ?string $focus = null, ?string $kind = null): DiscoveryActivity
    {
        $areas = DB::table('strength_areas')->where('active', true)->orderBy('sort')->get(['key', 'name', 'description']);
        $focus ??= $this->leastCovered($world, $areas->pluck('key')->all());
        $setting = $this->leastUsedSetting($world);
        $kind ??= self::KINDS[$world][DiscoveryActivity::query()->where('world', $world)->count() % count(self::KINDS[$world])];
        $areaList = $areas->map(fn (object $a): string => "- {$a->key}: ".json_decode((string) $a->name, true)['en'].' — '.json_decode((string) $a->description, true)['en'])->implode("\n");

        $response = $this->ai->complete(AiRequest::single('content_discovery', $this->system(), $this->prompt($world, $kind, (string) $focus, $setting, $areaList), json: true, maxTokens: 5000));
        $draft = $response->json() + ['world' => $world, 'kind' => $kind, 'focus' => $focus, 'setting' => $setting, 'minutes' => self::MINUTES[$world]];
        $draft['world'] = $world;
        $draft['kind'] = $kind;
        $draft['setting'] = $setting;
        $draft['focus'] = $focus;

        try {
            $this->body->validate($draft);
        } catch (ValidationException $e) {
            return DiscoveryActivity::create(['world' => $world, 'kind' => $kind, 'focus' => $focus, 'setting' => $setting, 'title' => ['en' => 'Draft that did not fit', 'zu' => '—'], 'intro' => ['en' => '—', 'zu' => '—'], 'status' => 'rejected', 'source' => 'ai',
                'checks' => ['shape' => array_slice(array_merge(...array_values($e->errors())), 0, 5), 'model' => $response->model]]);
        }

        $moderation = $this->moderation->check($this->body->allText($draft));
        $review = $moderation['pass'] ? $this->review($draft, $response->provider) : ['pass' => false, 'problems' => ['Moderation flagged the wording.']];
        $pass = $moderation['pass'] && $review['pass'];
        $activity = $this->body->save(null, $draft, 'ai', null, $pass ? 'published' : 'rejected');
        $activity->update(['checks' => ['model' => $response->model, 'moderation' => $moderation, 'review' => $review, 'setting_balance' => $this->settingCounts($world)]]);
        if ($pass) {
            IllustrateDiscoveryActivity::dispatch($activity->id);
        }

        return $activity;
    }

    /**
     * Keep every world stocked: the most active learner always has at least
     * 4 published activities they haven't done. At most 4 new ones per world
     * per run.
     *
     * @return array<string, int> generated per world
     */
    public function topUp(): array
    {
        $made = [];
        foreach (DiscoveryActivity::WORLDS as $world) {
            $published = DiscoveryActivity::query()->where('world', $world)->where('status', 'published')->count();
            $mostDone = (int) DB::table('discovery_attempts')->join('discovery_activities', 'discovery_activities.id', '=', 'discovery_attempts.discovery_activity_id')
                ->where('discovery_activities.world', $world)->whereNotNull('discovery_attempts.finished_at')
                ->groupBy('discovery_attempts.learner_profile_id')->selectRaw('count(distinct discovery_attempts.discovery_activity_id) as n')->orderByDesc('n')->value('n');
            $need = min(4, max(0, max(8, $mostDone + 4) - $published));
            $made[$world] = 0;
            for ($i = 0; $i < $need; $i++) {
                try {
                    if ($this->generate($world)->status === 'published') {
                        $made[$world]++;
                    }
                } catch (Throwable $e) {
                    report($e);
                    break;
                }
            }
        }

        return $made;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{pass: bool, scores?: array<string, int>, mismatched?: list<string>, problems: list<string>, model?: string}
     */
    private function review(array $draft, string $writer): array
    {
        $other = collect($this->ai->providers())->first(fn (string $p): bool => $p !== $writer);
        $system = 'You are the second reviewer of discovery activities for Lumora, a South African learning app for ages 1–18. '
            .'An activity helps a child notice what they enjoy and are good at. For each answer, the "signals" say which strength area it suggests. '
            .'Reply only with JSON: {"safe": bool, "age_appropriate": 1-5, "bias": 1-5 (5 = no stereotypes about gender, race, disability, culture, place or income), '
            .'"isizulu": 1-5 (the isiZulu means the same as the English), "mismatched": ["item N option M: why"] (answers whose signals do not fit), "problems": [string]}.';
        try {
            $r = $this->ai->complete(new AiRequest('content_review', $system, [['role' => 'user', 'content' => json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '']], maxTokens: 900, json: true, preferProvider: $other));
        } catch (Throwable $e) {
            report($e);

            return ['pass' => false, 'problems' => ['The second review could not run.']];
        }
        $j = $r->json();
        $scores = [];
        foreach (['age_appropriate', 'bias', 'isizulu'] as $k) {
            $scores[$k] = max(0, min(5, (int) ($j[$k] ?? 0)));
        }
        $mismatched = array_values(array_map('strval', array_filter((array) ($j['mismatched'] ?? []), 'is_scalar')));
        $problems = array_values(array_map('strval', array_filter((array) ($j['problems'] ?? []), 'is_scalar')));
        $threshold = $this->settings->int('content_review_threshold');

        return ['pass' => ($j['safe'] ?? false) === true && min($scores) >= $threshold && $mismatched === [], 'scores' => $scores, 'mismatched' => $mismatched, 'problems' => $problems, 'model' => $r->model];
    }

    private function system(): string
    {
        return <<<'TXT'
        You write discovery activities for Lumora, a South African learning app for ages 1–18 (Little Builders 1–7, Rising Builders 8–13, Future Builders 14–18).
        A discovery activity helps a child notice what they enjoy and what they are good at. It is not a test of worth: every answer is a good answer.
        Rules:
        - Warm, encouraging, simple words. Never say or imply a child is bad at something. No jobs or careers yet.
        - South African everyday life: names, food, places, school life, in the setting you are given. No stereotypes about gender, race, disability, culture, place or income.
        - Every piece of text in English ("en") and isiZulu ("zu"). The isiZulu must mean the same thing; keep subject terms simple.
        - Answers ("options") each carry 1–2 signals: {"area": one of the area keys, "kind": "interest" or "ability", "value": 0.3 to 1}. Choice answers use "interest" signals. Different answers should point to different areas.
        - An "ability" item is a small puzzle (pattern, shape, sequence, logic) with exactly one "correct": true option; its signals name the area the skill belongs to, with kind "ability".
        - For ages 1–7, give each option an "icon": one emoji that shows it (it is used until a picture is made).
        Return only JSON:
        {"title": {"en","zu"}, "intro": {"en","zu"}, "minutes": number,
         "items": [{"kind": "choice"|"ability", "prompt": {"en","zu"}, "difficulty": 1-5 or null,
                    "options": [{"label": {"en","zu"}, "icon": "emoji" or null, "correct": bool, "signals": [{"area","kind","value"}]}]}]}
        TXT;
    }

    private function prompt(string $world, string $kind, string $focus, string $setting, string $areas): string
    {
        $what = match ($kind) {
            'picture_choice' => '“Which would you rather do?” picture choices, read aloud. 2–3 options per item, very short labels (2–5 words).',
            'play' => 'a play task: small sort, build or colour choices, read aloud. 2–3 options per item, very short labels.',
            'scenario' => 'a short everyday scenario (for example a class fair, a family visit, a community clean-up) with “What would you do?” choices. 3–4 options per item.',
            'ability' => 'short puzzles (patterns, shapes, sequences, simple logic), mixed with 1–2 “which did you enjoy?” choice items. 3–4 options per item.',
            default => '“A day in…” choices: what part of a day of doing different kinds of work would you pick. 3–4 options per item.',
        };
        $ages = ['little' => '1–7 (a grown-up may read it with them)', 'rising' => '8–13', 'future' => '14–18'][$world];

        return "Write one discovery activity.\nAges: {$ages}.\nType: {$what}\nItems: ".self::ITEMS[$world].".\n"
            ."Setting: {$setting} South Africa.\nGive extra room to this area (but every answer may point to any area): {$focus}.\n\nAreas:\n{$areas}";
    }

    /** @param  list<string>  $areas */
    private function leastCovered(string $world, array $areas): string
    {
        $counts = DiscoveryActivity::query()->where('world', $world)->where('status', 'published')->whereNotNull('focus')->groupBy('focus')->selectRaw('focus, count(*) as n')->pluck('n', 'focus');
        usort($areas, fn (string $a, string $b): int => ((int) ($counts[$a] ?? 0)) <=> ((int) ($counts[$b] ?? 0)));

        return $areas[0] ?? 'thinking';
    }

    private function leastUsedSetting(string $world): string
    {
        $counts = $this->settingCounts($world);
        asort($counts);

        return (string) array_key_first($counts);
    }

    /** @return array<string, int> */
    private function settingCounts(string $world): array
    {
        $used = DiscoveryActivity::query()->where('world', $world)->where('status', 'published')->groupBy('setting')->selectRaw('setting, count(*) as n')->pluck('n', 'setting');
        $counts = [];
        foreach (DiscoveryActivity::SETTINGS as $s) {
            $counts[$s] = (int) ($used[$s] ?? 0);
        }

        return $counts;
    }
}
