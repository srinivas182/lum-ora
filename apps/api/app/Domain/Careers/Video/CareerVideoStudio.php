<?php

declare(strict_types=1);

namespace App\Domain\Careers\Video;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiRoutes;
use App\Domain\Ai\BudgetAlerts;
use App\Domain\Careers\CareerWriter;
use App\Domain\Content\Moderation;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
use App\Models\CareerVideo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * AI Career Video Studio v1 (Sprint 8D, spec §4.4; S8-4).
 *
 * 1. Script per age format: about 60 s (≈150 words) for 8–13 in simple
 *    words; about 90 s (≈220 words) for 14–18 with study routes. English is
 *    spoken; the isiZulu script is shown under the video.
 * 2. Checks: moderation, then a second model compares the script with the
 *    career record, the age fit, no salary promises, no real people, and
 *    that the isiZulu means the same. Only passing scripts become videos.
 * 3. Video: the HeyGen presenter (rotating stock avatars), polled until done,
 *    then the file is kept by Lumora. Labelled "Made with AI" everywhere.
 * 4. Budget: a monthly cap (Settings) and each video's cost counted in the
 *    AI budget; nothing is made when the AI budget is used up.
 *
 * Until a video is ready, the career page shows the script with read-aloud.
 */
final class CareerVideoStudio
{
    public const TIMEOUT_HOURS = 6;

    public function __construct(
        private readonly AiGateway $ai,
        private readonly Moderation $moderation,
        private readonly HeyGenPresenter $presenter,
        private readonly PlatformSettings $settings,
        private readonly AiRoutes $routes,
        private readonly CareerWriter $writer,
    ) {}

    /** @return array{polled: int, scripted: int, started: int} */
    public function run(int $scripts = 10): array
    {
        $out = ['polled' => 0, 'scripted' => 0, 'started' => 0];
        foreach (CareerVideo::query()->where('status', 'rendering')->get() as $v) {
            $this->poll($v);
            $out['polled']++;
        }
        if ($this->ai->available()) {
            // Careers and formats with no usable script yet (rejected ones get three tries).
            $done = [];
            foreach (CareerVideo::query()->where(fn ($q) => $q->where('status', '!=', 'rejected')->orWhere('attempts', '>=', 3))->get(['career_id', 'world']) as $v) {
                $done["{$v->career_id}:{$v->world}"] = true;
            }
            $missing = [];
            foreach (Career::query()->where('status', 'published')->orderBy('id')->get() as $c) {
                foreach (array_keys(CareerVideo::WORLDS) as $w) {
                    if (! isset($done["{$c->id}:{$w}"]) && count($missing) < $scripts) {
                        $missing[] = [$c, $w];
                    }
                }
            }
            foreach ($missing as [$career, $world]) {
                $out['scripted'] += $this->writeScript($career, $world)->status === 'scripted' ? 1 : 0;
            }
        }
        foreach (CareerVideo::query()->where('status', 'scripted')->orderBy('id')->limit(max(0, $this->remainingThisMonth()))->get() as $v) {
            $out['started'] += $this->render($v) ? 1 : 0;
        }

        return $out;
    }

    public function remainingThisMonth(): int
    {
        return max(0, $this->settings->int('career_video_monthly_cap') - CareerVideo::query()->where('render_started_at', '>=', now()->startOfMonth())->count());
    }

    public function writeScript(Career $career, string $world): CareerVideo
    {
        $words = CareerVideo::WORLDS[$world] ?? 150;
        $video = CareerVideo::query()->firstOrNew(['career_id' => $career->id, 'world' => $world]);
        $attempts = $video->exists ? $video->attempts + 1 : 1;
        $facts = $this->writer->facts($career) + ['about' => $career->about, 'day' => $career->day, 'skills' => $career->skills];
        $audience = $world === 'future'
            ? 'learners aged 14–18: about 90 seconds (about 220 words). Include the main study routes with their NQF levels and the school subjects that matter.'
            : 'learners aged 8–13: about 60 seconds (about 150 words), short sentences and everyday words. Mention one or two school subjects.';
        try {
            $r = $this->ai->complete(AiRequest::single('content_career_video',
                'You write the spoken script for a short career video presented by an AI presenter, for South African learners. '
                .'The presenter speaks to the learner warmly in the second person, describes the work and a day in the job, and ends with one encouraging line. '
                .'Never assume a gender for people in the job, never give salary figures or promise jobs, never name or imitate a real person or company. Only facts from the record. '
                .'Plain text only (no stage directions, no emojis). Reply only with JSON: {"script": {"en": "the spoken English script", "zu": "the same script in isiZulu"}}. Audience: '.$audience,
                json_encode($facts, JSON_UNESCAPED_UNICODE) ?: '', json: true, maxTokens: 2000));
            $script = (array) ($r->json()['script'] ?? []);
        } catch (Throwable $e) {
            report($e);

            return $this->saveScript($video, $career, $world, ['en' => '', 'zu' => ''], 'rejected', ['problems' => ['The script writer could not run.']], $attempts);
        }

        $en = is_string($script['en'] ?? null) ? trim($script['en']) : '';
        $zu = is_string($script['zu'] ?? null) ? trim($script['zu']) : '';
        $count = str_word_count($en);
        if ($en === '' || $zu === '' || $count < $words * 0.6 || $count > $words * 1.35 || mb_strlen($en) > 2400) {
            return $this->saveScript($video, $career, $world, ['en' => $en, 'zu' => $zu], 'rejected', ['problems' => ["The script length ({$count} words) is outside the range for this age."], 'model' => $r->model], $attempts);
        }
        $moderation = $this->moderation->check($en."\n".$zu);
        $review = $moderation['pass'] ? $this->review($facts, $world, ['en' => $en, 'zu' => $zu], $r->provider) : ['pass' => false, 'problems' => ['Moderation flagged the script.']];
        $pass = $moderation['pass'] && $review['pass'];

        return $this->saveScript($video, $career, $world, ['en' => $en, 'zu' => $zu], $pass ? 'scripted' : 'rejected', ['moderation' => $moderation, 'review' => $review, 'model' => $r->model, 'words' => $count], $pass ? 0 : $attempts);
    }

    /** Starts the HeyGen render, within the monthly cap and the AI budget. */
    public function render(CareerVideo $video): bool
    {
        if ($video->status !== 'scripted' || ! $this->presenter->available() || $this->remainingThisMonth() <= 0 || $this->routes->overBudget()) {
            return false;
        }
        $avatars = $this->presenter->avatars();
        // Presenters rotate across careers and formats, so no one face stands for a kind of job.
        $avatar = $avatars[($video->career_id + ($video->world === 'future' ? 1 : 0)) % count($avatars)];
        $career = $video->career;
        try {
            $made = $this->presenter->create((string) $video->script['en'], $avatar, ($career->title ?? 'Career').' · '.$video->world, $video->uuid);
        } catch (Throwable $e) {
            report($e);
            $video->forceFill(['error' => mb_substr($e->getMessage(), 0, 300), 'attempts' => $video->attempts + 1, 'status' => $video->attempts + 1 >= 3 ? 'failed' : 'scripted'])->save();

            return false;
        }
        $video->forceFill(['status' => 'rendering', 'provider' => 'heygen', 'provider_video_id' => $made['video_id'], 'avatar_id' => $avatar, 'render_started_at' => now(), 'error' => null])->save();
        DB::table('ai_usage')->insert([
            'purpose' => 'career_video', 'provider' => 'heygen', 'model' => 'avatar', 'learner_profile_id' => null,
            'input_tokens' => 0, 'output_tokens' => 0, 'cost_micro_usd' => $this->settings->int('career_video_cost_cents') * 10_000, 'created_at' => now(),
        ]);
        app(BudgetAlerts::class)->check();

        return true;
    }

    public function poll(CareerVideo $video): void
    {
        if ($video->status !== 'rendering' || $video->provider_video_id === null) {
            return;
        }
        try {
            $s = $this->presenter->status($video->provider_video_id);
        } catch (Throwable $e) {
            report($e);

            return;
        }
        if ($s['status'] === 'completed' && $s['video_url'] !== null) {
            try {
                $base = "career-videos/{$video->uuid}";
                Storage::disk('public')->put("{$base}.mp4", $this->presenter->download($s['video_url']));
                $poster = null;
                if ($s['thumbnail_url'] !== null) {
                    Storage::disk('public')->put("{$base}.jpg", $this->presenter->download($s['thumbnail_url']));
                    $poster = "{$base}.jpg";
                }
            } catch (Throwable $e) {
                report($e);

                return; // try again on the next run; HeyGen gives a fresh URL each time
            }
            $video->forceFill(['status' => 'ready', 'video_path' => "{$base}.mp4", 'poster_path' => $poster, 'duration' => $s['duration'], 'ready_at' => now()])->save();

            return;
        }
        if ($s['status'] === 'failed' || $s['status'] === 'cancelled' || ($video->render_started_at !== null && $video->render_started_at->lt(now()->subHours(self::TIMEOUT_HOURS)))) {
            $video->forceFill(['status' => 'failed', 'error' => $s['error'] ?? 'The video took too long.'])->save();
        }
    }

    /**
     * What the career page shows for this world: the video when ready,
     * otherwise the checked script for read-aloud; null for ages 1–7 or when
     * no script has passed yet.
     *
     * @return ?array{status: string, url: ?string, poster: ?string, script: string, made_with_ai: bool, duration: ?float}
     */
    public function forPage(Career $career, string $world, string $lang): ?array
    {
        if (! isset(CareerVideo::WORLDS[$world])) {
            return null;
        }
        $v = CareerVideo::query()->where('career_id', $career->id)->where('world', $world)->whereIn('status', ['scripted', 'rendering', 'ready', 'failed'])->first();
        if ($v === null || ($v->script['en'] ?? '') === '') {
            return null;
        }
        $ready = $v->status === 'ready' && $v->video_path !== null;

        return [
            'status' => $ready ? 'ready' : 'script',
            'url' => $ready ? Storage::disk('public')->url((string) $v->video_path) : null,
            'poster' => $ready && $v->poster_path !== null ? Storage::disk('public')->url($v->poster_path) : null,
            'script' => (string) ($v->script[$lang] ?? $v->script['en']),
            'made_with_ai' => true,
            'duration' => $v->duration !== null ? (float) $v->duration : null,
        ];
    }

    /**
     * @param  array{en: string, zu: string}  $script
     * @param  array<string, mixed>  $checks
     */
    private function saveScript(CareerVideo $video, Career $career, string $world, array $script, string $status, array $checks, int $attempts): CareerVideo
    {
        // A new script replaces an old video only when it passed.
        if ($video->exists && $status === 'rejected' && in_array($video->status, ['scripted', 'rendering', 'ready'], true)) {
            $video->forceFill(['checks' => $checks + ['kept_previous' => true]])->save();

            return $video;
        }
        $video->forceFill([
            'career_id' => $career->id, 'world' => $world, 'status' => $status, 'script' => $script, 'checks' => $checks, 'attempts' => $attempts,
            'provider_video_id' => null, 'video_path' => null, 'poster_path' => null, 'duration' => null, 'ready_at' => null, 'render_started_at' => null, 'error' => null,
        ])->save();

        return $video;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array{en: string, zu: string}  $script
     * @return array{pass: bool, problems?: list<string>, model?: string}
     */
    private function review(array $facts, string $world, array $script, string $writer): array
    {
        $other = collect($this->ai->providers())->first(fn (string $p): bool => $p !== $writer);
        try {
            $r = $this->ai->complete(new AiRequest('content_review',
                'You check the spoken script of an AI presenter career video for South African learners aged '.($world === 'future' ? '14–18' : '8–13').' against the career record. '
                .'Reply only with JSON: {"matches_record": bool, "age_ok": bool, "no_salary_promises": bool, "no_real_people": bool, "gender_neutral": bool, "isizulu_same": bool, "problems": [string]}.',
                [['role' => 'user', 'content' => json_encode(['record' => $facts, 'script' => $script], JSON_UNESCAPED_UNICODE) ?: '']], maxTokens: 500, json: true, preferProvider: $other));
            $j = $r->json();
        } catch (Throwable $e) {
            report($e);

            return ['pass' => false, 'problems' => ['The script check could not run.']];
        }
        $pass = true;
        foreach (['matches_record', 'age_ok', 'no_salary_promises', 'no_real_people', 'gender_neutral', 'isizulu_same'] as $k) {
            $pass = $pass && ($j[$k] ?? false) === true;
        }

        return ['pass' => $pass, 'problems' => array_values(array_map('strval', array_filter((array) ($j['problems'] ?? []), 'is_scalar'))), 'model' => $r->model];
    }
}
