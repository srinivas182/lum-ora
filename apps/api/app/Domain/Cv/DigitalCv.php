<?php

declare(strict_types=1);

namespace App\Domain\Cv;

use App\Domain\Content\Moderation;
use App\Domain\Notifications\Notifier;
use App\Domain\Portfolio\Portfolio;
use App\Domain\Schools\SchoolHub;
use App\Domain\Strengths\StrengthMap;
use App\Models\LearnerProfile;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The digital CV (Sprint 16A).
 *
 * Built from what Lumora already knows (grade, subjects, Strength Map,
 * portfolio projects, badges, careers) plus the learner's own words (a
 * headline, "about me", activities). The learner chooses which sections
 * show; marks are off by default. Nothing private is ever on it: no surname
 * unless typed, no age, birthday, phone or address; a contact e-mail only
 * from age 16. Downloads as a PDF; share links expire, can be revoked, are
 * hidden from search engines, and the parent is told when one is made.
 */
final class DigitalCv
{
    public const MIN_AGE = 13;

    public const CONTACT_AGE = 16;

    public const SECTIONS = ['school', 'subjects', 'marks', 'strengths', 'projects', 'badges', 'careers', 'activities'];

    public const DEFAULT_SECTIONS = ['school' => true, 'subjects' => true, 'marks' => false, 'strengths' => true, 'projects' => true, 'badges' => true, 'careers' => true, 'activities' => true];

    public const LINK_DAYS = [7, 30, 90];

    public const MAX_LINKS = 5;

    public function __construct(
        private readonly Portfolio $portfolio,
        private readonly StrengthMap $strengths,
        private readonly SchoolHub $schools,
        private readonly Moderation $moderation,
        private readonly Notifier $notifier,
    ) {}

    public function allowed(LearnerProfile $learner): bool
    {
        return $learner->age() >= self::MIN_AGE;
    }

    /** @return array{display_name: ?string, headline: ?string, about: ?string, activities: list<array{title: string, where: ?string, year: ?string, detail: ?string}>, contact_email: ?string, sections: array<string, bool>} */
    public function editable(LearnerProfile $learner): array
    {
        $row = DB::table('learner_cvs')->where('learner_profile_id', $learner->id)->first();
        $sections = self::DEFAULT_SECTIONS;
        foreach ((array) json_decode((string) ($row->sections ?? '{}'), true) as $k => $v) {
            if (array_key_exists((string) $k, $sections)) {
                $sections[(string) $k] = (bool) $v;
            }
        }
        $activities = array_values(array_map(fn (array $a): array => ['title' => (string) ($a['title'] ?? ''), 'where' => $a['where'] ?? null, 'year' => $a['year'] ?? null, 'detail' => $a['detail'] ?? null],
            array_filter((array) json_decode((string) ($row->activities ?? '[]'), true), 'is_array')));

        return ['display_name' => $row->display_name ?? null, 'headline' => $row->headline ?? null, 'about' => $row->about ?? null, 'activities' => $activities,
            'contact_email' => $learner->age() >= self::CONTACT_AGE ? ($row->contact_email ?? null) : null, 'sections' => $sections];
    }

    /** @param  array<string, mixed>  $data */
    public function save(LearnerProfile $learner, array $data): void
    {
        $v = Validator::make($data, [
            'display_name' => ['nullable', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:140'],
            'about' => ['nullable', 'string', 'max:800'],
            'activities' => ['present', 'array', 'max:10'],
            'activities.*.title' => ['required', 'string', 'max:120'],
            'activities.*.where' => ['nullable', 'string', 'max:120'],
            'activities.*.year' => ['nullable', 'string', 'max:20'],
            'activities.*.detail' => ['nullable', 'string', 'max:300'],
            'contact_email' => ['nullable', 'email:rfc', 'max:191'],
            'sections' => ['required', 'array'],
            'sections.*' => ['boolean'],
        ])->validate();
        $texts = array_filter(array_merge([$v['display_name'] ?? null, $v['headline'] ?? null, $v['about'] ?? null], ...array_map(fn (array $a): array => [$a['title'], $a['where'] ?? null, $a['detail'] ?? null], $v['activities'])));
        foreach ($texts as $text) {
            if (! $this->moderation->check((string) $text)['pass']) {
                throw ValidationException::withMessages(['about' => 'Please keep your CV kind and free of personal details like phone numbers or addresses.']);
            }
        }
        $sections = array_intersect_key(array_map('boolval', $v['sections']), self::DEFAULT_SECTIONS) + self::DEFAULT_SECTIONS;
        DB::table('learner_cvs')->updateOrInsert(['learner_profile_id' => $learner->id], [
            'display_name' => $v['display_name'] ?? null, 'headline' => $v['headline'] ?? null, 'about' => $v['about'] ?? null,
            'activities' => json_encode(array_map(fn (array $a): array => ['title' => $a['title'], 'where' => $a['where'] ?? null, 'year' => $a['year'] ?? null, 'detail' => $a['detail'] ?? null], $v['activities'])),
            'contact_email' => $learner->age() >= self::CONTACT_AGE ? ($v['contact_email'] ?? null) : null,
            'sections' => json_encode($sections), 'updated_at' => now(), 'created_at' => now(),
        ]);
        activity('learning')->performedOn($learner)->event('cv_saved')->log('CV updated');
    }

    /**
     * The CV as it is shown and printed: only the sections the learner chose.
     *
     * @return array<string, mixed>
     */
    public function document(LearnerProfile $learner): array
    {
        $e = $this->editable($learner);
        $on = $e['sections'];
        $doc = ['name' => $e['display_name'] ?: $learner->first_name, 'headline' => $e['headline'], 'about' => $e['about'], 'contact_email' => $e['contact_email'],
            'grade' => DB::table('grades')->where('id', $learner->grade_id)->value('name'), 'language' => $learner->home_language, 'sections' => $on, 'updated' => now()->toDateString()];
        $doc['school'] = $on['school'] ? ($this->schools->current($learner)['school'] ?? null) : null;
        $subjects = DB::table('learner_subjects')->join('subjects', 'subjects.id', '=', 'learner_subjects.subject_id')->where('learner_profile_id', $learner->id)->where('learner_subjects.grade_id', $learner->grade_id)->pluck('subjects.name', 'subjects.id');
        $marks = $on['marks'] ? DB::table('learner_marks')->where('learner_profile_id', $learner->id)->whereNotNull('current')->pluck('current', 'subject_id') : collect();
        $doc['subjects'] = $on['subjects'] ? $subjects->map(fn ($name, $id): array => ['name' => (string) $name, 'mark' => isset($marks[$id]) ? (int) $marks[$id] : null])->sortBy('name')->values()->all() : [];
        $map = $this->strengths->forLearner($learner, 'en');
        $doc['strengths'] = $on['strengths'] ? collect($map['areas'])->filter(fn (array $a): bool => (int) $a['glow'] > 0)->sortByDesc('glow')->take(3)->map(fn (array $a): string => (string) $a['name'])->values()->all() : [];
        $portfolio = $this->portfolio->show($learner);
        $doc['projects'] = $on['projects'] ? array_map(fn (array $p): array => ['title' => (string) $p['title'], 'summary' => $p['summary'] ?? null, 'skill' => $p['skill']['key'], 'done' => isset($p['done_at']) ? substr((string) $p['done_at'], 0, 10) : null], array_slice($portfolio['projects'], 0, 6)) : [];
        $doc['badges'] = $on['badges'] ? array_map(fn (array $b): string => (string) ($b['title']['en'] ?? $b['key']), array_slice($portfolio['badges'], 0, 8)) : [];
        $doc['milestones'] = $portfolio['milestones'];
        $doc['careers'] = $on['careers'] ? DB::table('saved_careers')->join('careers', 'careers.id', '=', 'saved_careers.career_id')->where('learner_profile_id', $learner->id)->orderByDesc('saved_careers.created_at')->limit(5)->pluck('careers.title')->map(fn ($t): string => (string) $t)->all() : [];
        $doc['activities'] = $on['activities'] ? $e['activities'] : [];

        return $doc;
    }

    public function pdf(LearnerProfile $learner): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('Helvetica');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('cv.document', ['cv' => $this->document($learner), 'print' => true])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(LearnerProfile $learner): string
    {
        return Str::slug(($this->editable($learner)['display_name'] ?: $learner->first_name).' CV').'.pdf';
    }

    /**
     * @return array{url: string, link: array<string, mixed>}
     */
    public function createLink(LearnerProfile $learner, int $days): array
    {
        if (! in_array($days, self::LINK_DAYS, true)) {
            throw ValidationException::withMessages(['days' => 'Choose 7, 30 or 90 days.']);
        }
        if (DB::table('cv_share_links')->where('learner_profile_id', $learner->id)->whereNull('revoked_at')->where('expires_at', '>', now())->count() >= self::MAX_LINKS) {
            throw ValidationException::withMessages(['days' => 'You have 5 links already. Turn one off first.']);
        }
        $token = Str::random(32);
        $id = DB::table('cv_share_links')->insertGetId(['learner_profile_id' => $learner->id, 'token_hash' => hash('sha256', $token), 'token_hint' => substr($token, 0, 6),
            'expires_at' => now()->addDays($days), 'created_at' => now(), 'updated_at' => now()]);
        activity('learning')->performedOn($learner)->withProperties(['days' => $days])->event('cv_link_created')->log('CV share link created');
        if ($learner->guardian !== null) {
            $this->notifier->send($learner->guardian, 'cv_shared', ['title' => "{$learner->first_name} shared their CV", 'body' => "A link to {$learner->first_name}’s Lumora CV was made. It works for {$days} days and can be turned off any time.",
                'title_zu' => "U-{$learner->first_name} wabelane nge-CV yakhe", 'body_zu' => "Kwenziwe isixhumanisi se-CV ka-{$learner->first_name}. Sisebenza izinsuku ezingu-{$days} futhi singavalwa noma nini.", 'url' => '/parent']);
        }

        return ['url' => url("/cv/{$token}"), 'link' => $this->linkView((object) DB::table('cv_share_links')->where('id', $id)->first())];
    }

    public function revoke(LearnerProfile $learner, int $id): void
    {
        DB::table('cv_share_links')->where('learner_profile_id', $learner->id)->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        activity('learning')->performedOn($learner)->event('cv_link_revoked')->log('CV share link turned off');
    }

    /** @return list<array<string, mixed>> */
    public function links(LearnerProfile $learner): array
    {
        return DB::table('cv_share_links')->where('learner_profile_id', $learner->id)->orderByDesc('id')->limit(20)->get()->map(fn (object $l): array => $this->linkView($l))->values()->all();
    }

    /** The learner a live link points to, counting the view. */
    public function resolve(string $token): ?LearnerProfile
    {
        if (strlen($token) !== 32) {
            return null;
        }
        $link = DB::table('cv_share_links')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        if ($link === null) {
            return null;
        }
        DB::table('cv_share_links')->where('id', $link->id)->update(['views' => DB::raw('views + 1'), 'last_viewed_at' => now()]);
        $learner = LearnerProfile::query()->find($link->learner_profile_id);

        return $learner !== null && $this->allowed($learner) ? $learner : null;
    }

    /** @return array<string, mixed> */
    private function linkView(object $l): array
    {
        $expires = Carbon::parse((string) $l->expires_at);

        return ['id' => (int) $l->id, 'hint' => (string) $l->token_hint, 'expires_at' => $expires->toDateString(), 'active' => $l->revoked_at === null && $expires->isFuture(),
            'views' => (int) $l->views, 'last_viewed_at' => $l->last_viewed_at !== null ? Carbon::parse((string) $l->last_viewed_at)->toDateString() : null];
    }
}
