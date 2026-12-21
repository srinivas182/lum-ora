<?php

declare(strict_types=1);

namespace App\Domain\Universities;

use App\Models\Career;
use App\Models\Institution;
use App\Models\Programme;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * University requirements database (Sprint 13A, S13-1, S13-2).
 *
 * Nothing here is invented: programmes come from HQ (by hand or CSV) with a
 * source link and the admission year, start as drafts, and reach learners
 * only once published and verified by a named person. A verification older
 * than 12 months is shown as "check with the university".
 */
final class UniversityData
{
    public const QUALIFICATIONS = ['degree', 'extended_degree', 'diploma', 'higher_certificate'];

    public const STALE_MONTHS = 12;

    /** APS counting rules (used by the Sprint 14 calculator). */
    public const APS_SCALES = ['levels', 'levels_with_90', 'percent'];

    public const LO_RULES = ['exclude', 'include', 'half'];

    /** The common rule, until HQ sets each university's own from its prospectus. */
    public const DEFAULT_APS_RULES = ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'levels', 'notes' => 'Default rule: not yet checked against this university’s prospectus.'];

    /** @param  array<string, mixed>  $data */
    public function saveInstitution(Institution $institution, array $data, User $by): void
    {
        $v = Validator::make($data, [
            'short_name' => ['required', 'string', 'max:24'],
            'website' => ['nullable', 'url', 'max:191'],
            'active' => ['required', 'boolean'],
            'aps_rules.subjects' => ['required', 'integer', 'min:4', 'max:7'],
            'aps_rules.life_orientation' => ['required', Rule::in(self::LO_RULES)],
            'aps_rules.scale' => ['required', Rule::in(self::APS_SCALES)],
            'aps_rules.notes' => ['nullable', 'string', 'max:500'],
            'aps_rules_verified' => ['sometimes', 'boolean'],
        ])->validate();
        $institution->forceFill([
            'short_name' => $v['short_name'], 'website' => $v['website'] ?? null, 'active' => $v['active'],
            'aps_rules' => ['subjects' => (int) $v['aps_rules']['subjects'], 'life_orientation' => $v['aps_rules']['life_orientation'], 'scale' => $v['aps_rules']['scale'], 'notes' => $v['aps_rules']['notes'] ?? null],
        ] + (($v['aps_rules_verified'] ?? false) ? ['aps_rules_verified_at' => now()] : []))->save();
        activity('universities')->causedBy($by)->performedOn($institution)->withProperties(['changes' => array_keys($institution->getChanges())])->event('institution_updated')->log('University updated');
    }

    /**
     * Creates or updates a programme. Any change to the facts sends it back to
     * draft and clears the verification, so learners never see unchecked data.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveProgramme(?Programme $programme, array $data, User $by): Programme
    {
        $v = Validator::make($data, [
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'name' => ['required', 'string', 'max:200'],
            'faculty' => ['nullable', 'string', 'max:160'],
            'qualification' => ['required', Rule::in(self::QUALIFICATIONS)],
            'nqf_level' => ['nullable', 'integer', 'min:5', 'max:10'],
            'min_aps' => ['required', 'integer', 'min:0', 'max:700'],
            'aps_maths_lit' => ['nullable', 'integer', 'min:0', 'max:700'],
            'duration_years' => ['nullable', 'integer', 'min:1', 'max:7'],
            'source_url' => ['required', 'url', 'max:191'],
            'requirements_year' => ['required', 'integer', 'min:2025', 'max:2035'],
            'notes' => ['nullable', 'string', 'max:500'],
            'requirements' => ['present', 'array', 'max:12'],
            'requirements.*.subject' => ['required', 'string', 'exists:subjects,code'],
            'requirements.*.min_level' => ['required', 'integer', 'min:1', 'max:7'],
            'requirements.*.alt_group' => ['nullable', 'string', 'size:1', 'regex:/^[A-H]$/'],
            'careers' => ['present', 'array', 'max:20'],
            'careers.*' => ['string', 'exists:careers,slug'],
        ])->validate();

        return DB::transaction(function () use ($programme, $v, $by): Programme {
            $facts = array_intersect_key($v, array_flip(['institution_id', 'name', 'faculty', 'qualification', 'nqf_level', 'min_aps', 'aps_maths_lit', 'duration_years', 'source_url', 'requirements_year', 'notes']));
            $programme ??= new Programme;
            $before = $programme->exists ? $this->fingerprint($programme) : null;
            $programme->forceFill($facts + ['status' => $programme->status ?? 'draft'])->save();
            $subjects = Subject::query()->whereIn('code', array_column($v['requirements'], 'subject'))->pluck('id', 'code');
            DB::table('programme_subject_requirements')->where('programme_id', $programme->id)->delete();
            foreach ($v['requirements'] as $r) {
                DB::table('programme_subject_requirements')->insertOrIgnore(['programme_id' => $programme->id, 'subject_id' => $subjects[$r['subject']], 'min_level' => (int) $r['min_level'], 'alt_group' => $r['alt_group'] ?? null]);
            }
            $programme->careers()->sync(Career::query()->whereIn('slug', $v['careers'])->pluck('id')->all());
            if ($before !== null && $before !== $this->fingerprint($programme->refresh())) {
                $programme->forceFill(['status' => 'draft', 'verified_at' => null, 'verified_by_user_id' => null])->save();
            }
            activity('universities')->causedBy($by)->performedOn($programme)->event($before === null ? 'programme_created' : 'programme_updated')->log('Programme saved');

            return $programme;
        });
    }

    /** "Verified by (name) on (date)": checked against the source, and published. */
    public function verify(Programme $programme, User $by): void
    {
        $programme->forceFill(['status' => 'published', 'verified_at' => now(), 'verified_by_user_id' => $by->id])->save();
        activity('universities')->causedBy($by)->performedOn($programme)->event('programme_verified')->log('Programme verified against its source');
    }

    public function unpublish(Programme $programme, User $by): void
    {
        $programme->forceFill(['status' => 'draft'])->save();
        activity('universities')->causedBy($by)->performedOn($programme)->event('programme_unpublished')->log('Programme taken off learner pages');
    }

    /**
     * Imports programmes from CSV (as drafts to verify). Columns:
     * institution, name, faculty, qualification, nqf_level, min_aps, aps_maths_lit,
     * duration_years, source_url, requirements_year, requirements, careers.
     * requirements: "MATH:5|TECH_MATH:5;PHYS_SCI:5;EN_HL:4|EN_FAL:5" (";" between
     * requirements, "|" for "one of").
     *
     * @return array{created: int, updated: int, errors: list<string>}
     */
    public function importCsv(string $csv, User $by): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($csv)) ?: [], fn (string $l): bool => trim($l) !== ''));
        $header = array_map(fn ($h): string => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), escape: ''));
        $needed = ['institution', 'name', 'qualification', 'min_aps', 'source_url', 'requirements_year'];
        if (array_diff($needed, $header) !== []) {
            throw ValidationException::withMessages(['csv' => 'Missing columns: '.implode(', ', array_diff($needed, $header)).'.']);
        }
        $institutions = Institution::query()->get()->flatMap(fn (Institution $i): array => [strtolower((string) $i->short_name) => $i->id, strtolower($i->slug) => $i->id]);
        $out = ['created' => 0, 'updated' => 0, 'errors' => []];
        foreach (array_slice($lines, 0, 1000) as $n => $line) {
            $row = array_combine($header, array_pad(str_getcsv($line, escape: ''), count($header), ''));
            $institution = $institutions[strtolower(trim((string) $row['institution']))] ?? null;
            if ($institution === null) {
                $out['errors'][] = 'Line '.($n + 2).': unknown university “'.$row['institution'].'”.';

                continue;
            }
            $requirements = [];
            $group = 'A';
            foreach (array_filter(array_map('trim', explode(';', (string) ($row['requirements'] ?? '')))) as $part) {
                $options = array_filter(array_map('trim', explode('|', $part)));
                foreach ($options as $option) {
                    [$code, $level] = array_pad(explode(':', $option), 2, '');
                    $requirements[] = ['subject' => strtoupper($code), 'min_level' => (int) $level, 'alt_group' => count($options) > 1 ? $group : null];
                }
                if (count($options) > 1) {
                    $group = chr(ord($group) + 1);
                }
            }
            $data = [
                'institution_id' => $institution, 'name' => trim((string) $row['name']), 'faculty' => ($row['faculty'] ?? '') ?: null, 'qualification' => trim((string) $row['qualification']),
                'nqf_level' => ($row['nqf_level'] ?? '') !== '' ? (int) $row['nqf_level'] : null, 'min_aps' => (int) $row['min_aps'], 'aps_maths_lit' => ($row['aps_maths_lit'] ?? '') !== '' ? (int) $row['aps_maths_lit'] : null,
                'duration_years' => ($row['duration_years'] ?? '') !== '' ? (int) $row['duration_years'] : null, 'source_url' => trim((string) $row['source_url']), 'requirements_year' => (int) $row['requirements_year'],
                'requirements' => $requirements, 'careers' => array_values(array_filter(array_map('trim', explode(',', (string) ($row['careers'] ?? ''))))), 'notes' => null,
            ];
            $existing = Programme::query()->where('institution_id', $institution)->where('name', $data['name'])->where('qualification', $data['qualification'])->first();
            try {
                $this->saveProgramme($existing, $data, $by);
                $existing === null ? $out['created']++ : $out['updated']++;
            } catch (ValidationException $e) {
                $out['errors'][] = 'Line '.($n + 2).': '.collect($e->errors())->flatten()->first();
            }
        }
        activity('universities')->causedBy($by)->withProperties(['created' => $out['created'], 'updated' => $out['updated'], 'errors' => count($out['errors'])])->event('programmes_imported')->log('Programmes imported from CSV');

        return $out;
    }

    /**
     * Published, verified programmes that lead to a career, for learners.
     *
     * @return list<array<string, mixed>>
     */
    public function whereToStudy(Career $career): array
    {
        return Programme::query()->with(['institution', 'requiredSubjects'])->join('career_programme', 'career_programme.programme_id', '=', 'programmes.id')
            ->where('career_programme.career_id', $career->id)->where('programmes.status', 'published')->whereNotNull('programmes.verified_at')
            ->orderBy('programmes.min_aps')->limit(30)->get(['programmes.*'])
            ->map(fn (Programme $p): array => $this->view($p))->values()->all();
    }

    /** @return array<string, mixed> */
    public function view(Programme $p): array
    {
        $groups = [];
        foreach ($p->requiredSubjects as $s) {
            $pivot = $s->getRelationValue('pivot');
            $key = $pivot?->getAttribute('alt_group') ?? 'one-'.$s->id;
            $groups[$key][] = ['code' => $s->code, 'name' => $s->name, 'min_level' => (int) $pivot?->getAttribute('min_level')];
        }

        return [
            'id' => $p->id, 'name' => $p->name, 'faculty' => $p->faculty, 'qualification' => $p->qualification, 'nqf_level' => $p->nqf_level, 'min_aps' => $p->min_aps, 'aps_maths_lit' => $p->aps_maths_lit,
            'duration_years' => $p->duration_years, 'source_url' => $p->source_url, 'requirements_year' => $p->requirements_year,
            'institution' => ['slug' => $p->institution->slug, 'name' => $p->institution->name, 'short_name' => $p->institution->short_name, 'province' => $p->institution->province],
            'requirements' => array_values($groups),
            'verified_at' => $p->verified_at?->toDateString(), 'stale' => $p->verified_at === null || $p->verified_at->lt(now()->subMonths(self::STALE_MONTHS)),
        ];
    }

    private function fingerprint(Programme $p): string
    {
        $req = DB::table('programme_subject_requirements')->where('programme_id', $p->id)->orderBy('subject_id')->get(['subject_id', 'min_level', 'alt_group'])->toJson();

        return md5(json_encode([$p->institution_id, $p->name, $p->qualification, $p->nqf_level, $p->min_aps, $p->aps_maths_lit, $p->duration_years, $p->source_url, $p->requirements_year]).$req);
    }
}
