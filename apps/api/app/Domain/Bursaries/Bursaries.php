<?php

declare(strict_types=1);

namespace App\Domain\Bursaries;

use App\Domain\Notifications\Notifier;
use App\Domain\Progress\LearningDays;
use App\Models\Bursary;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bursaries (Sprint 15, S15-1 to S15-5).
 *
 * Listings are entered or imported by HQ with a source link, start as
 * drafts, and reach learners only once verified by a named person; any
 * change to the facts returns a bursary to draft. Learners aged 13–18 search
 * and save them, and get reminders when a saved bursary opens and 14 and 3
 * days before it closes.
 */
final class Bursaries
{
    public const FIELDS = ['engineering', 'health', 'science', 'it', 'commerce', 'education', 'law', 'humanities', 'arts', 'agriculture', 'built_environment', 'mining'];

    public const LEVELS = ['university', 'tvet', 'any'];

    public const COVERS = ['tuition', 'accommodation', 'books', 'meals', 'stipend', 'laptop'];

    public const DEADLINES = ['2w' => 14, '1m' => 31, '3m' => 92];

    public const STALE_MONTHS = 6;

    public const MIN_AGE = 13;

    /** SA OFO occupation code prefixes → study fields, most specific first (S15-3). */
    private const OFO_FIELDS = [
        '2161' => 'built_environment', '2164' => 'built_environment', '2165' => 'built_environment', '214' => 'engineering', '215' => 'engineering', '211' => 'science', '212' => 'science', '213' => 'science',
        '22' => 'health', '32' => 'health', '23' => 'education', '25' => 'it', '35' => 'it', '261' => 'law', '262' => 'humanities', '263' => 'humanities', '264' => 'arts', '265' => 'arts', '216' => 'arts',
        '24' => 'commerce', '33' => 'commerce', '12' => 'commerce', '13' => 'commerce', '14' => 'commerce', '11' => 'commerce', '31' => 'engineering', '34' => 'humanities',
        '61' => 'agriculture', '62' => 'agriculture', '63' => 'agriculture', '64' => 'built_environment', '6' => 'engineering', '7' => 'engineering',
    ];

    public function __construct(private readonly Notifier $notifier) {}

    public static function fieldForOfo(?string $ofo): ?string
    {
        if ($ofo === null || $ofo === '') {
            return null;
        }
        foreach (self::OFO_FIELDS as $prefix => $field) {
            if (str_starts_with($ofo, (string) $prefix)) {
                return $field;
            }
        }

        return null;
    }

    public function allowed(LearnerProfile $learner): bool
    {
        return $learner->age() >= self::MIN_AGE;
    }

    /**
     * Creates or updates a bursary as a draft; a change to any fact clears the verification.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Bursary $bursary, array $data, User $by): Bursary
    {
        $v = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'provider' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'fields' => ['present', 'array', 'max:12'], 'fields.*' => [Rule::in(self::FIELDS)],
            'provinces' => ['present', 'array', 'max:9'], 'provinces.*' => [Rule::in(array_keys((array) config('lumora.provinces')))],
            'levels' => ['present', 'array', 'max:3'], 'levels.*' => [Rule::in(self::LEVELS)],
            'covers' => ['present', 'array', 'max:6'], 'covers.*' => [Rule::in(self::COVERS)],
            'opens_on' => ['nullable', 'date'],
            'closes_on' => ['nullable', 'date', 'after_or_equal:opens_on', 'required_unless:rolling,true'],
            'rolling' => ['required', 'boolean'],
            'url' => ['required', 'url', 'max:255'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ])->validate();
        $facts = ['name' => $v['name'], 'provider' => $v['provider'], 'description' => $v['description'] ?? null, 'requirements' => $v['requirements'] ?? null, 'fields' => array_values(array_unique($v['fields'])),
            'provinces' => $v['provinces'] === [] ? null : array_values(array_unique($v['provinces'])), 'levels' => array_values(array_unique($v['levels'])), 'covers' => array_values(array_unique($v['covers'])),
            'opens_on' => $v['opens_on'] ?? null, 'closes_on' => (bool) $v['rolling'] ? null : $v['closes_on'], 'rolling' => (bool) $v['rolling'], 'url' => $v['url'], 'source_url' => $v['source_url'] ?? null];
        $bursary ??= new Bursary;
        $before = $bursary->exists ? $this->fingerprint($bursary) : null;
        $bursary->forceFill($facts + ['notes' => $v['notes'] ?? null])->save();
        if ($bursary->slug === null) {
            $bursary->forceFill(['slug' => Str::limit(Str::slug($bursary->provider.' '.$bursary->name), 100, '').'-'.$bursary->id])->save();
        }
        if ($before !== null && $before !== $this->fingerprint($bursary)) {
            $bursary->forceFill(['status' => 'draft', 'verified_at' => null, 'verified_by_user_id' => null])->save();
        }
        activity('bursaries')->causedBy($by)->performedOn($bursary)->event($before === null ? 'bursary_created' : 'bursary_updated')->log('Bursary saved');

        return $bursary;
    }

    public function verify(Bursary $bursary, User $by): void
    {
        $bursary->forceFill(['status' => 'published', 'verified_at' => now(), 'verified_by_user_id' => $by->id])->save();
        activity('bursaries')->causedBy($by)->performedOn($bursary)->event('bursary_verified')->log('Bursary verified against its source');
    }

    public function unpublish(Bursary $bursary, User $by): void
    {
        $bursary->forceFill(['status' => 'draft'])->save();
        activity('bursaries')->causedBy($by)->performedOn($bursary)->event('bursary_unpublished')->log('Bursary taken off learner pages');
    }

    /**
     * CSV import (drafts). Columns: name, provider, description, fields, provinces, levels, covers,
     * opens_on, closes_on, url, source_url, requirements. Lists are separated by "|"; empty
     * provinces = national; empty closes_on = open all year.
     *
     * @return array{created: int, updated: int, errors: list<string>}
     */
    public function importCsv(string $csv, User $by): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($csv)) ?: [], fn (string $l): bool => trim($l) !== ''));
        $header = array_map(fn ($h): string => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), escape: ''));
        $needed = ['name', 'provider', 'fields', 'url'];
        if (array_diff($needed, $header) !== []) {
            throw ValidationException::withMessages(['csv' => 'Missing columns: '.implode(', ', array_diff($needed, $header)).'.']);
        }
        $list = fn (string $v): array => array_values(array_filter(array_map(fn (string $x): string => strtolower(trim($x)), explode('|', $v))));
        $out = ['created' => 0, 'updated' => 0, 'errors' => []];
        foreach (array_slice($lines, 0, 1000) as $n => $line) {
            $row = array_combine($header, array_pad(str_getcsv($line, escape: ''), count($header), ''));
            $closes = trim((string) ($row['closes_on'] ?? ''));
            $data = ['name' => trim((string) $row['name']), 'provider' => trim((string) $row['provider']), 'description' => ($row['description'] ?? '') ?: null, 'requirements' => ($row['requirements'] ?? '') ?: null,
                'fields' => $list((string) $row['fields']), 'provinces' => array_map('strtoupper', $list((string) ($row['provinces'] ?? ''))), 'levels' => $list((string) ($row['levels'] ?? '')) ?: ['any'],
                'covers' => $list((string) ($row['covers'] ?? '')), 'opens_on' => ($row['opens_on'] ?? '') ?: null, 'closes_on' => $closes ?: null, 'rolling' => $closes === '',
                'url' => trim((string) $row['url']), 'source_url' => ($row['source_url'] ?? '') ?: null, 'notes' => null];
            $existing = Bursary::query()->where('provider', $data['provider'])->where('name', $data['name'])->first();
            try {
                $this->save($existing, $data, $by);
                $existing === null ? $out['created']++ : $out['updated']++;
            } catch (ValidationException $e) {
                $out['errors'][] = 'Line '.($n + 2).': '.collect($e->errors())->flatten()->first();
            }
        }
        activity('bursaries')->causedBy($by)->withProperties(['created' => $out['created'], 'updated' => $out['updated'], 'errors' => count($out['errors'])])->event('bursaries_imported')->log('Bursaries imported from CSV');

        return $out;
    }

    /**
     * Fields of the learner's saved careers (S15-3).
     *
     * @return list<string>
     */
    public function careerFields(LearnerProfile $learner): array
    {
        $ofo = DB::table('saved_careers')->join('careers', 'careers.id', '=', 'saved_careers.career_id')->where('learner_profile_id', $learner->id)->pluck('careers.ofo_code');

        return array_values(array_unique(array_filter($ofo->map(fn ($c): ?string => self::fieldForOfo(is_string($c) ? $c : null))->all())));
    }

    /**
     * Published, verified, still-open bursaries matching the filters.
     *
     * @param  array{q?: string|null, field?: string|null, province?: string|null, level?: string|null, cover?: string|null, deadline?: string|null, saved?: bool}  $f
     * @return array{bursaries: list<array<string, mixed>>, career_fields: list<string>}
     */
    public function search(LearnerProfile $learner, array $f): array
    {
        $today = now(LearningDays::ZONE)->toDateString();
        $q = Bursary::query()->where('status', 'published')->whereNotNull('verified_at')->where(fn ($w) => $w->where('rolling', true)->orWhere('closes_on', '>=', $today));
        $search = trim((string) ($f['q'] ?? ''));
        if ($search !== '') {
            $term = '%'.mb_substr($search, 0, 60).'%';
            $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('provider', 'ilike', $term)->orWhere('description', 'ilike', $term));
        }
        if (($f['field'] ?? null) !== null) {
            $q->whereJsonContains('fields', $f['field']);
        }
        if (($f['province'] ?? null) !== null) {
            $q->where(fn ($w) => $w->whereNull('provinces')->orWhereJsonContains('provinces', $f['province']));
        }
        if (($f['level'] ?? null) !== null) {
            $q->where(fn ($w) => $w->whereJsonContains('levels', $f['level'])->orWhereJsonContains('levels', 'any'));
        }
        if (($f['cover'] ?? null) !== null) {
            $q->whereJsonContains('covers', $f['cover']);
        }
        if (($f['deadline'] ?? null) === 'rolling') {
            $q->where('rolling', true);
        } elseif (isset(self::DEADLINES[$f['deadline'] ?? ''])) {
            $q->where('rolling', false)->where('closes_on', '<=', now(LearningDays::ZONE)->addDays(self::DEADLINES[(string) $f['deadline']])->toDateString());
        }
        $saved = DB::table('bursary_saves')->where('learner_profile_id', $learner->id)->pluck('bursary_id')->all();
        if ($f['saved'] ?? false) {
            $q->whereIn('id', $saved);
        }
        $fields = $this->careerFields($learner);
        $rows = $q->limit(300)->get()->map(fn (Bursary $b): array => $this->view($b, in_array($b->id, $saved, true), $fields))->all();
        usort($rows, fn (array $a, array $b): int => [! $a['for_you'], $a['closes_on'] ?? '9999-12-31', $a['name']] <=> [! $b['for_you'], $b['closes_on'] ?? '9999-12-31', $b['name']]);

        return ['bursaries' => $rows, 'career_fields' => $fields];
    }

    /**
     * @param  list<string>  $careerFields
     * @return array<string, mixed>
     */
    public function view(Bursary $b, bool $saved, array $careerFields): array
    {
        $today = now(LearningDays::ZONE)->startOfDay();

        return [
            'slug' => $b->slug, 'name' => $b->name, 'provider' => $b->provider, 'description' => $b->description, 'requirements' => $b->requirements,
            'fields' => $b->fields ?? [], 'provinces' => $b->provinces, 'levels' => $b->levels ?? [], 'covers' => $b->covers ?? [],
            'opens_on' => $b->opens_on?->toDateString(), 'closes_on' => $b->closes_on?->toDateString(), 'rolling' => $b->rolling,
            'open' => $b->opens_on === null || $b->opens_on->lte($today), 'days_left' => $b->closes_on === null ? null : (int) $today->diffInDays($b->closes_on->copy()->startOfDay(), false),
            'url' => $b->url, 'verified_at' => $b->verified_at?->toDateString(), 'stale' => $b->verified_at === null || $b->verified_at->lt(now()->subMonths(self::STALE_MONTHS)),
            'saved' => $saved, 'for_you' => array_intersect($b->fields ?? [], $careerFields) !== [],
        ];
    }

    public function setSaved(LearnerProfile $learner, Bursary $bursary, bool $save): void
    {
        if ($save) {
            abort_unless($bursary->status === 'published' && $bursary->verified_at !== null, 404);
            if (DB::table('bursary_saves')->where('learner_profile_id', $learner->id)->count() >= 50) {
                throw ValidationException::withMessages(['bursary' => 'You can save up to 50 bursaries.']);
            }
            DB::table('bursary_saves')->insertOrIgnore(['learner_profile_id' => $learner->id, 'bursary_id' => $bursary->id, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('bursary_saves')->where('learner_profile_id', $learner->id)->where('bursary_id', $bursary->id)->delete();
        }
    }

    /**
     * Daily: "applications open", then 14 and 3 days before closing, once each (S15-4).
     */
    public function sendReminders(?Carbon $now = null): int
    {
        $today = ($now ?? now())->copy()->setTimezone(LearningDays::ZONE)->startOfDay();
        $sent = 0;
        $rows = DB::table('bursary_saves')->join('bursaries', 'bursaries.id', '=', 'bursary_saves.bursary_id')
            ->where('bursaries.status', 'published')->whereNotNull('bursaries.verified_at')
            ->where(fn ($w) => $w->whereNull('bursaries.closes_on')->orWhere('bursaries.closes_on', '>=', $today->toDateString()))
            ->get(['bursary_saves.learner_profile_id', 'bursary_saves.created_at as saved_at', 'bursaries.id', 'bursaries.slug', 'bursaries.name', 'bursaries.provider', 'bursaries.opens_on', 'bursaries.closes_on']);
        foreach ($rows as $r) {
            $stage = null;
            $closes = $r->closes_on !== null ? Carbon::parse((string) $r->closes_on, LearningDays::ZONE)->startOfDay() : null;
            $opens = $r->opens_on !== null ? Carbon::parse((string) $r->opens_on, LearningDays::ZONE)->startOfDay() : null;
            $left = $closes === null ? null : (int) $today->diffInDays($closes, false);
            if ($left !== null && $left <= 3) {
                $stage = '3d';
            } elseif ($left !== null && $left <= 14) {
                $stage = '14d';
            } elseif ($opens !== null && $opens->lte($today) && Carbon::parse((string) $r->saved_at)->lt($opens)) {
                $stage = 'opens';
            }
            if ($stage === null || DB::table('bursary_reminders')->where(['learner_profile_id' => $r->learner_profile_id, 'bursary_id' => $r->id, 'stage' => $stage])->exists()) {
                continue;
            }
            // Never send the 14-day reminder after the 3-day one.
            if ($stage === '14d' && DB::table('bursary_reminders')->where(['learner_profile_id' => $r->learner_profile_id, 'bursary_id' => $r->id, 'stage' => '3d'])->exists()) {
                continue;
            }
            $learner = LearnerProfile::query()->find($r->learner_profile_id);
            if ($learner === null) {
                continue;
            }
            $date = $closes?->format('j M Y') ?? '';
            [$title, $body, $titleZu, $bodyZu] = match ($stage) {
                'opens' => ["Applications are open: {$r->name}", "{$r->provider} is taking applications now. Closes {$date}.", "Izicelo zivuliwe: {$r->name}", "I-{$r->provider} yamukela izicelo manje. Ivala ngo-{$date}."],
                '3d' => ["3 days left: {$r->name}", "Applications close on {$date}. Have you applied?", "Kusele izinsuku ezi-3: {$r->name}", "Izicelo zivala ngo-{$date}. Usufakile isicelo?"],
                default => ["2 weeks left: {$r->name}", "Applications close on {$date}. Start gathering your documents.", "Kusele amasonto ama-2: {$r->name}", "Izicelo zivala ngo-{$date}. Qala ukuqoqa amaphepha akho."],
            };
            DB::table('bursary_reminders')->insertOrIgnore(['learner_profile_id' => $r->learner_profile_id, 'bursary_id' => $r->id, 'stage' => $stage, 'sent_at' => now()]);
            $this->notifier->send($learner, 'bursary_deadline', ['title' => $title, 'body' => $body, 'title_zu' => $titleZu, 'body_zu' => $bodyZu, 'url' => "/learn/bursaries?b={$r->slug}", 'params' => [(string) $r->name, $date]]);
            $sent++;
        }

        return $sent;
    }

    private function fingerprint(Bursary $b): string
    {
        return md5((string) json_encode([$b->name, $b->provider, $b->description, $b->requirements, $b->fields, $b->provinces, $b->levels, $b->covers, $b->opens_on?->toDateString(), $b->closes_on?->toDateString(), $b->rolling, $b->url, $b->source_url]));
    }
}
