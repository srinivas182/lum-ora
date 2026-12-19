<?php

declare(strict_types=1);

namespace App\Domain\Careers;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
use App\Models\CareerPath;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes and checks career records automatically (Sprint 8B, S8-1).
 *
 * 1. The content model writes the name, "about", "a day in this job" and
 *    skills in English and isiZulu, for a Grade 7–12 reader, and may suggest
 *    better study routes.
 * 2. Moderation runs on all text.
 * 3. A second model fact-checks the record against what is known: the OFO
 *    code and title, subjects, routes and NQF levels for South Africa; it
 *    also checks the wording assumes no gender, no salary promises, and that
 *    the isiZulu means the same.
 * 4. Pass → published with today's date; fail → stays draft with the
 *    problems recorded, and the next top-up tries again.
 *
 * `recheck()` re-runs the whole cycle for records last checked more than
 * `careers_recheck_months` ago (yearly by default).
 */
final class CareerWriter
{
    public function __construct(private readonly AiGateway $ai, private readonly Moderation $moderation, private readonly PlatformSettings $settings) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** @return array{published: int, failed: int} */
    public function topUp(int $limit = 20): array
    {
        $ids = Career::query()->where('status', 'draft')->where(fn ($q) => $q->whereNull('checks->attempts')->orWhere('checks->attempts', '<', 3))
            ->orderByRaw('helper_icon is null')->orderBy('id')->limit($limit)->pluck('id');

        return $this->run($ids->all());
    }

    /** @return array{published: int, failed: int} */
    public function recheck(int $limit = 40): array
    {
        $months = max(1, $this->settings->int('careers_recheck_months'));
        $ids = Career::query()->where('status', 'published')->where('source_type', '!=', 'hq')
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMonths($months)->toDateString()))
            ->orderBy('checked_at')->limit($limit)->pluck('id');

        return $this->run($ids->all());
    }

    /**
     * @param  list<int>  $ids
     * @return array{published: int, failed: int}
     */
    private function run(array $ids): array
    {
        $out = ['published' => 0, 'failed' => 0];
        foreach ($ids as $id) {
            $career = Career::query()->find($id);
            if ($career !== null) {
                $this->write($career) ? $out['published']++ : $out['failed']++;
            }
        }

        return $out;
    }

    public function write(Career $career): bool
    {
        $facts = $this->facts($career);
        $attempts = (int) ($career->checks['attempts'] ?? 0) + 1;
        try {
            $r = $this->ai->complete(AiRequest::single('content_careers',
                'You write career profiles for South African learners in Grades 7–12 (and simple ones for younger children). Plain, warm, accurate. '
                .'Never assume a gender (use “they” or the job name). No salary figures or promises of jobs. South African context (SAQA/NQF, TVET colleges, universities of technology, SETAs, learnerships). '
                .'English and isiZulu with the same meaning. Reply only with JSON: {"name": {"en", "zu"}, "about": {"en": "1–2 sentences, under 220 characters", "zu"}, '
                .'"day": {"en": "a day in this job, 2–3 sentences, under 360 characters", "zu"}, "skills": {"en": [3–5 short skills], "zu": [same, in isiZulu]}, '
                .'"little": {"en": "for ages 1–7: one short sentence about how this person helps us", "zu", "name": {"en": "the simple word a young child uses, e.g. Farmer, Teacher, Doctor", "zu"}}, "paths": [{"route": one of university|uot|tvet|learnership|apprenticeship|short_course, "nqf": 1–10, "description": {"en", "zu"}, "duration": "e.g. 3 years"}]}',
                json_encode($facts, JSON_UNESCAPED_UNICODE) ?: '', json: true, maxTokens: 2500));
            $j = $r->json();
        } catch (Throwable $e) {
            report($e);
            $career->forceFill(['checks' => ['attempts' => $attempts, 'problems' => ['The writer could not run.']]])->save();

            return false;
        }

        $record = $this->shape($j);
        if ($record === null) {
            $career->forceFill(['checks' => ['attempts' => $attempts, 'problems' => ['The writer’s reply was incomplete.'], 'model' => $r->model]])->save();

            return false;
        }

        $text = implode("\n", array_merge(array_values($record['name']), array_values($record['about']), array_values($record['day']), $record['skills']['en'], $record['skills']['zu'], [$record['little']['en'], $record['little']['zu']], array_values($record['little']['name'] ?? []),
            array_merge(...array_map(fn (array $p): array => array_values($p['description']), $record['paths'] ?: [['description' => []]]))));
        $moderation = $this->moderation->check($text);
        $review = $moderation['pass'] ? $this->review($facts, $record, $r->provider) : ['pass' => false, 'problems' => ['Moderation flagged the text.']];
        $pass = $moderation['pass'] && $review['pass'];
        $checks = ['attempts' => $pass ? 0 : $attempts, 'moderation' => $moderation, 'review' => $review, 'model' => $r->model, 'at' => now()->toIso8601String()];

        if (! $pass) {
            // A failed recheck keeps the published text (it passed before); the problem is shown in HQ and the next run tries again.
            $career->forceFill(['checks' => $checks])->save();

            return false;
        }

        DB::transaction(function () use ($career, $record, $checks): void {
            $career->forceFill([
                'name' => $record['name'], 'title' => $record['name']['en'], 'about' => $record['about'], 'summary' => $record['about']['en'], 'day' => $record['day'], 'skills' => $record['skills'],
                'checks' => $checks + ['little' => $record['little']], 'status' => 'published', 'source_type' => $career->source_type === 'hq' ? 'hq' : 'ai', 'checked_at' => now()->toDateString(),
            ])->save();
            if ($record['paths'] !== []) {
                CareerPath::query()->where('career_id', $career->id)->delete();
                foreach ($record['paths'] as $i => $p) {
                    CareerPath::create(['career_id' => $career->id, 'route' => $p['route'], 'nqf' => $p['nqf'], 'description' => $p['description'], 'duration' => $p['duration'], 'position' => $i + 1]);
                }
                $career->forceFill(['nqf_min' => min(array_column($record['paths'], 'nqf')), 'nqf_max' => max(array_column($record['paths'], 'nqf'))])->save();
            }
        });

        return true;
    }

    /** @return array<string, mixed> */
    public function facts(Career $career): array
    {
        return [
            'title' => $career->title, 'ofo_code' => $career->ofo_code, 'ofo_version' => $career->ofo_code !== null ? 'OFO 2021' : null,
            'high_demand' => $career->demand === 'high', 'sources' => $career->sources,
            'areas' => $career->areaWeights(),
            'subjects' => DB::table('career_subjects')->join('subjects', 'subjects.id', '=', 'career_subjects.subject_id')->where('career_id', $career->id)->pluck('career_subjects.need', 'subjects.name')->all(),
            'typical_paths' => CareerPath::query()->where('career_id', $career->id)->orderBy('position')->get()->map(fn (CareerPath $p): array => ['route' => $p->route, 'nqf' => $p->nqf, 'description' => $p->description['en'] ?? ''])->all(),
        ];
    }

    /**
     * @param  array<mixed>  $j
     * @return ?array{name: array{en: string, zu: string}, about: array{en: string, zu: string}, day: array{en: string, zu: string}, skills: array{en: list<string>, zu: list<string>}, little: array{en: string, zu: string, name?: array{en: string, zu: string}}, paths: list<array{route: string, nqf: int, description: array{en: string, zu: string}, duration: ?string}>}
     */
    public function shape(array $j): ?array
    {
        $pair = function (mixed $v, int $max): ?array {
            $v = (array) $v;
            $en = is_string($v['en'] ?? null) ? trim($v['en']) : '';
            $zu = is_string($v['zu'] ?? null) ? trim($v['zu']) : '';

            return $en !== '' && $zu !== '' && mb_strlen($en) <= $max && mb_strlen($zu) <= (int) ($max * 1.6) ? ['en' => $en, 'zu' => $zu] : null;
        };
        $name = $pair($j['name'] ?? null, 80);
        $about = $pair($j['about'] ?? null, 260);
        $day = $pair($j['day'] ?? null, 420);
        $little = $pair($j['little'] ?? null, 160);
        $littleName = $pair(((array) ($j['little'] ?? []))['name'] ?? null, 40);
        $skills = (array) ($j['skills'] ?? []);
        $en = array_values(array_filter(array_map(fn ($s): string => is_string($s) ? trim($s) : '', (array) ($skills['en'] ?? [])), fn (string $s): bool => $s !== '' && mb_strlen($s) <= 60));
        $zu = array_values(array_filter(array_map(fn ($s): string => is_string($s) ? trim($s) : '', (array) ($skills['zu'] ?? [])), fn (string $s): bool => $s !== '' && mb_strlen($s) <= 90));
        if ($name === null || $about === null || $day === null || $little === null || count($en) < 2 || count($en) !== count($zu)) {
            return null;
        }
        $paths = [];
        foreach (array_slice((array) ($j['paths'] ?? []), 0, 4) as $p) {
            $p = (array) $p;
            $desc = $pair($p['description'] ?? null, 200);
            $nqf = (int) ($p['nqf'] ?? 0);
            if ($desc !== null && in_array($p['route'] ?? null, CareerPath::ROUTES, true) && $nqf >= 1 && $nqf <= 10) {
                $paths[] = ['route' => (string) $p['route'], 'nqf' => $nqf, 'description' => $desc, 'duration' => is_string($p['duration'] ?? null) ? mb_substr($p['duration'], 0, 40) : null];
            }
        }

        return ['name' => $name, 'about' => $about, 'day' => $day, 'skills' => ['en' => array_slice($en, 0, 5), 'zu' => array_slice($zu, 0, 5)], 'little' => $little + ($littleName !== null ? ['name' => $littleName] : []), 'paths' => $paths];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $record
     * @return array{pass: bool, problems?: list<string>, model?: string}
     */
    private function review(array $facts, array $record, string $writer): array
    {
        $other = collect($this->ai->providers())->first(fn (string $p): bool => $p !== $writer);
        try {
            $r = $this->ai->complete(new AiRequest('content_review',
                'You fact-check a career profile for South African school learners against the facts given (OFO 2021 code and title, subjects, typical routes). '
                .'Reply only with JSON: {"matches_occupation": bool, "facts_correct": bool, "routes_realistic_sa": bool, "nqf_correct": bool, "gender_neutral": bool, "no_salary_promises": bool, "isizulu_same": bool, "age_ok": bool, "problems": [string]}.',
                [['role' => 'user', 'content' => json_encode(['facts' => $facts, 'record' => $record], JSON_UNESCAPED_UNICODE) ?: '']], maxTokens: 600, json: true, preferProvider: $other));
            $j = $r->json();
        } catch (Throwable $e) {
            report($e);

            return ['pass' => false, 'problems' => ['The fact-check could not run.']];
        }
        $pass = true;
        foreach (['matches_occupation', 'facts_correct', 'routes_realistic_sa', 'nqf_correct', 'gender_neutral', 'no_salary_promises', 'isizulu_same', 'age_ok'] as $k) {
            $pass = $pass && ($j[$k] ?? false) === true;
        }

        return ['pass' => $pass, 'problems' => array_values(array_map('strval', array_filter((array) ($j['problems'] ?? []), 'is_scalar'))), 'model' => $r->model];
    }
}
