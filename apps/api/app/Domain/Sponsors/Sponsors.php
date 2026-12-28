<?php

declare(strict_types=1);

namespace App\Domain\Sponsors;

use App\Domain\Platform\PlatformSettings;
use App\Models\CareerTalk;
use App\Models\Competition;
use App\Models\LearnerProfile;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\User;
use App\Support\SimplePdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sponsors (Sprint 22B).
 *
 * HQ keeps sponsor records (S22-6) and attaches sponsorships to Career Talks
 * and competitions, which learners see as "Brought to you by …". Each
 * sponsorship is invoiced (S22-7) and reported (S22-8). Reports hold counts
 * only, and any count below 5 is shown as "fewer than 5": sponsors never
 * receive learner data.
 */
final class Sponsors
{
    public const SMALL = 5;

    public const VAT_RATE = 15;

    public function __construct(private readonly PlatformSettings $settings) {}

    /** @param array<string, mixed> $data */
    public function save(?Sponsor $s, array $data, ?UploadedFile $logo, User $by): Sponsor
    {
        $v = Validator::make($data + ['logo' => $logo], [
            'name' => ['required', 'string', 'max:160'], 'website' => ['nullable', 'url:https,http', 'max:190'], 'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email:rfc', 'max:190'], 'vat_number' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:300'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])], 'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
        ])->validate();
        $s ??= new Sponsor(['status' => 'active']);
        $s->fill(array_intersect_key($v, array_flip(['name', 'website', 'contact_name', 'contact_email', 'vat_number', 'address', 'status'])));
        if ($logo !== null) {
            if ($s->logo_path !== null) {
                Storage::disk('local')->delete($s->logo_path);
            }
            $s->logo_path = $logo->storeAs('sponsor-logos', Str::uuid().'.'.$logo->extension(), 'local') ?: null;
        }
        $s->save();
        activity('sponsors')->causedBy($by)->performedOn($s)->event('sponsor_saved')->log('Sponsor saved');

        return $s;
    }

    /** @param array<string, mixed> $data */
    public function sponsor(Sponsor $s, array $data, User $by): Sponsorship
    {
        $v = Validator::make($data, [
            'kind' => ['required', Rule::in(['talk', 'competition'])], 'ref' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'], 'description' => ['nullable', 'string', 'max:200'],
        ])->validate();
        $ref = $v['kind'] === 'talk' ? CareerTalk::query()->where('uuid', $v['ref'])->first() : Competition::query()->where('uuid', $v['ref'])->first();
        if ($ref === null) {
            throw ValidationException::withMessages(['ref' => 'Choose a Career Talk or competition.']);
        }
        if (Sponsorship::query()->where('kind', $v['kind'])->where('ref_id', $ref->id)->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['ref' => 'This already has a sponsor.']);
        }
        $amount = (int) round((float) $v['amount'] * 100);
        $title = $ref instanceof CareerTalk ? 'Career Talk: '.$ref->title : 'Competition: '.(string) ($ref->title['en'] ?? '');
        $sp = Sponsorship::query()->create(['sponsor_id' => $s->id, 'kind' => $v['kind'], 'ref_id' => $ref->id, 'amount_cents' => $amount, 'description' => mb_substr((string) ($v['description'] ?? '') ?: 'Sponsorship of the '.$title, 0, 200),
            'status' => 'draft', 'created_by_user_id' => $by->id]);
        activity('sponsors')->causedBy($by)->performedOn($sp)->event('sponsorship_created')->log('Sponsorship created');

        return $sp;
    }

    public function invoice(Sponsorship $sp, User $by): void
    {
        if ($sp->status !== 'draft') {
            throw ValidationException::withMessages(['invoice' => 'This sponsorship is already invoiced.']);
        }
        DB::transaction(function () use ($sp): void {
            $year = now('Africa/Johannesburg')->format('Y');
            DB::table('sponsorships')->where('id', $sp->id)->lockForUpdate()->first();
            DB::statement('LOCK TABLE sponsorships IN SHARE ROW EXCLUSIVE MODE'); // one invoice number at a time
            $n = Sponsorship::query()->where('invoice_number', 'like', "INV-{$year}-%")->count() + 1;
            $vat = $this->settings->vatRegistered() ? (int) round($sp->amount_cents * self::VAT_RATE / (100 + self::VAT_RATE)) : 0;
            $sp->forceFill(['status' => 'invoiced', 'invoice_number' => sprintf('INV-%s-%04d', $year, $n), 'vat_cents' => $vat, 'invoiced_at' => now(), 'due_on' => now()->addDays(30)->toDateString()])->save();
        });
        activity('sponsors')->causedBy($by)->performedOn($sp)->event('sponsorship_invoiced')->log('Sponsorship invoiced');
    }

    public function markPaid(Sponsorship $sp, User $by): void
    {
        if ($sp->status !== 'invoiced') {
            throw ValidationException::withMessages(['invoice' => 'Only an invoiced sponsorship can be marked paid.']);
        }
        $sp->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        activity('sponsors')->causedBy($by)->performedOn($sp)->event('sponsorship_paid')->log('Sponsorship paid');
    }

    public function cancel(Sponsorship $sp, User $by): void
    {
        if ($sp->status === 'paid') {
            throw ValidationException::withMessages(['invoice' => 'A paid sponsorship can’t be cancelled here; refund it with a credit note.']);
        }
        $sp->forceFill(['status' => 'cancelled'])->save();
        activity('sponsors')->causedBy($by)->performedOn($sp)->event('sponsorship_cancelled')->log('Sponsorship cancelled');
    }

    public function invoicePdf(Sponsorship $sp): string
    {
        if ($sp->invoice_number === null) {
            throw ValidationException::withMessages(['invoice' => 'Issue the invoice first.']);
        }
        $vatNumber = $this->settings->text('vat_number');
        $tax = $vatNumber !== '' && $sp->vat_cents > 0;
        $rand = fn (int $c): string => 'R'.number_format($c / 100, 2, '.', ' ');
        $s = $sp->sponsor;
        $pdf = new SimplePdf(($tax ? 'Tax invoice ' : 'Invoice ').$sp->invoice_number);
        $pdf->band(90, 'FF8A65');
        $pdf->at(50, SimplePdf::HEIGHT - 52, 'Lumora', 26, true, 'FFFFFF');
        $pdf->at(50, SimplePdf::HEIGHT - 72, 'Learning for every age', 10, false, 'FFFFFF');
        $pdf->at(400, SimplePdf::HEIGHT - 52, $tax ? 'TAX INVOICE' : 'INVOICE', 16, true, 'FFFFFF');
        $pdf->moveTo(SimplePdf::HEIGHT - 120);
        $pdf->text($this->settings->text('business_name') ?: 'Lumora', 11, true);
        foreach (array_filter([$this->settings->text('business_address'), $vatNumber !== '' ? "VAT number: {$vatNumber}" : '', $this->settings->text('support_email')]) as $line) {
            $pdf->text($line, 9);
        }
        $pdf->space(12);
        $pdf->text('Bill to', 9, true);
        foreach (array_filter([$s->name, (string) $s->address, $s->vat_number ? 'VAT number: '.$s->vat_number : '', $s->contact_name ? 'Attention: '.$s->contact_name : '']) as $line) {
            $pdf->text($line, 9);
        }
        $pdf->space(12);
        $pdf->row([[50, 'Invoice number', true], [200, (string) $sp->invoice_number]]);
        $pdf->row([[50, 'Date', true], [200, $sp->invoiced_at?->timezone('Africa/Johannesburg')->format('j F Y') ?? '']]);
        $pdf->row([[50, 'Due', true], [200, $sp->due_on?->format('j F Y') ?? '']]);
        if ($sp->status === 'paid') {
            $pdf->row([[50, 'Paid', true], [200, $sp->paid_at?->timezone('Africa/Johannesburg')->format('j F Y') ?? '']]);
        }
        $pdf->space(12)->rule();
        $pdf->row([[50, 'Description', true], [0, 'Amount', true, 540]]);
        $pdf->row([[50, mb_substr($sp->description, 0, 80)], [0, $rand($sp->amount_cents), false, 540]]);
        $pdf->rule();
        if ($tax) {
            $pdf->row([[300, 'Amount excluding VAT'], [0, $rand($sp->amount_cents - $sp->vat_cents), false, 540]]);
            $pdf->row([[300, 'VAT at 15%'], [0, $rand($sp->vat_cents), false, 540]]);
        }
        $pdf->row([[300, $sp->status === 'paid' ? 'Total paid' : 'Total due', true], [0, $rand($sp->amount_cents), true, 540]], 12);
        $pdf->space(24);
        $pdf->text('Please pay by EFT within 30 days, using the invoice number as the reference.', 9, false, 50, '6B6B7B');
        $pdf->text('Sponsors receive counts only; Lumora never shares learner data.', 9, false, 50, '6B6B7B');

        return $pdf->output();
    }

    /**
     * Privacy-safe report: counts only, any count below 5 shown as "fewer than 5".
     *
     * @return array{title: string, sponsor: string, kind: string, when: ?string, figures: list<array{label: string, value: string}>, ages: list<array{label: string, value: string}>, provinces: list<array{label: string, value: string}>}
     */
    public function report(Sponsorship $sp): array
    {
        $fmt = fn (int $n): string => $n > 0 && $n < self::SMALL ? 'fewer than '.self::SMALL : (string) $n;
        if ($sp->kind === 'talk') {
            $t = CareerTalk::query()->findOrFail($sp->ref_id);
            $learners = LearnerProfile::query()->whereIn('id', $t->registrations()->where('status', 'registered')->pluck('learner_profile_id'))->get();
            $figures = [
                ['label' => 'Registered', 'value' => $fmt($learners->count())],
                ['label' => 'Joined live', 'value' => $fmt($t->registrations()->whereNotNull('joined_at')->count())],
                ['label' => 'Peak viewers', 'value' => $fmt($t->peak_viewers)],
                ['label' => 'Questions asked', 'value' => $fmt($t->questions()->count())],
                ['label' => 'Questions answered', 'value' => $fmt($t->questions()->where('status', 'answered')->count())],
                ['label' => 'Recording views', 'value' => (string) $t->recording_views],
            ];
            $title = $t->title;
            $when = $t->starts_at->setTimezone('Africa/Johannesburg')->format('j F Y, H:i');
        } else {
            $c = Competition::query()->findOrFail($sp->ref_id);
            $entries = $c->entries()->where('status', 'submitted');
            $learners = LearnerProfile::query()->whereIn('id', (clone $entries)->pluck('learner_profile_id'))->get();
            $figures = [
                ['label' => 'Entries', 'value' => $fmt($learners->count())],
                ['label' => 'Entries scored by judges', 'value' => $fmt((int) DB::table('judge_scores')->join('competition_entries', 'competition_entries.id', '=', 'judge_scores.competition_entry_id')->where('competition_entries.competition_id', $c->id)->where('judge_scores.conflict', false)->distinct()->count('judge_scores.competition_entry_id'))],
                ['label' => 'Winners and mentions', 'value' => $fmt((clone $entries)->whereNotNull('award')->count())],
            ];
            $title = (string) ($c->title['en'] ?? '');
            $when = $c->closes_at->setTimezone('Africa/Johannesburg')->format('j F Y');
        }

        return ['title' => $title, 'sponsor' => $sp->sponsor->name, 'kind' => $sp->kind, 'when' => $when, 'figures' => $figures, 'ages' => $this->ages($learners, $fmt), 'provinces' => $this->provinces($learners, $fmt)];
    }

    public function reportCsv(Sponsorship $sp): string
    {
        $r = $this->report($sp);
        $rows = [['Section', 'Measure', 'Value'], ['About', 'Sponsor', $r['sponsor']], ['About', ucfirst($r['kind']), $r['title']], ['About', 'Date', (string) $r['when']]];
        foreach (['figures' => 'Figures', 'ages' => 'Age band', 'provinces' => 'Province'] as $k => $section) {
            foreach ($r[$k] as $row) {
                $rows[] = [$section, $row['label'], $row['value']];
            }
        }
        $esc = fn (string $v): string => '"'.str_replace('"', '""', preg_match('/^[=+\-@]/', $v) === 1 ? "'".$v : $v).'"';

        return implode("\n", array_map(fn (array $r): string => implode(',', array_map($esc, $r)), $rows))."\n";
    }

    public function reportPdf(Sponsorship $sp): string
    {
        $r = $this->report($sp);
        $pdf = new SimplePdf('Sponsor report');
        $pdf->band(90, 'FF8A65');
        $pdf->at(50, SimplePdf::HEIGHT - 52, 'Lumora', 26, true, 'FFFFFF');
        $pdf->at(360, SimplePdf::HEIGHT - 52, 'SPONSOR REPORT', 16, true, 'FFFFFF');
        $pdf->moveTo(SimplePdf::HEIGHT - 120);
        $pdf->text($r['title'], 14, true);
        $pdf->text(($r['kind'] === 'talk' ? 'Career Talk' : 'Competition').' · '.$r['when'].' · Brought to you by '.$r['sponsor'], 10);
        $pdf->space(12)->rule();
        foreach (['figures' => 'Results', 'ages' => 'Ages', 'provinces' => 'Provinces'] as $k => $h) {
            $pdf->space(6)->text($h, 11, true);
            foreach ($r[$k] as $row) {
                $pdf->row([[60, $row['label']], [0, $row['value'], false, 540]]);
            }
        }
        $pdf->space(18);
        $pdf->text('Counts only. Any number below 5 is shown as "fewer than 5" so no learner can be identified.', 9, false, 50, '6B6B7B');
        $pdf->text('Lumora never shares names, contact details or other learner data with sponsors.', 9, false, 50, '6B6B7B');

        return $pdf->output();
    }

    /** @return array{name: string, logo: ?string, website: ?string}|null */
    public function badge(string $kind, int $id): ?array
    {
        $sp = Sponsorship::query()->with('sponsor')->where('kind', $kind)->where('ref_id', $id)->where('status', '!=', 'cancelled')->first();
        if ($sp === null || $sp->sponsor->status !== 'active') {
            return null;
        }

        return ['name' => $sp->sponsor->name, 'logo' => $sp->sponsor->logo_path !== null ? '/sponsors/'.$sp->sponsor->uuid.'/logo' : null, 'website' => $sp->sponsor->website];
    }

    /**
     * @param  Collection<int, LearnerProfile>  $learners
     * @return list<array{label: string, value: string}>
     */
    private function ages(Collection $learners, \Closure $fmt): array
    {
        $bands = ['8–12' => [8, 12], '13–15' => [13, 15], '16–18' => [16, 18]];
        $out = [];
        foreach ($bands as $label => [$lo, $hi]) {
            $out[] = ['label' => $label, 'value' => $fmt($learners->filter(fn (LearnerProfile $l): bool => $l->age() >= $lo && $l->age() <= $hi)->count())];
        }

        return $out;
    }

    /**
     * @param  Collection<int, LearnerProfile>  $learners
     * @return list<array{label: string, value: string}>
     */
    private function provinces(Collection $learners, \Closure $fmt): array
    {
        $names = (array) config('lumora.provinces');
        $rows = DB::table('school_learners')->join('schools', 'schools.id', '=', 'school_learners.school_id')->whereIn('school_learners.learner_profile_id', $learners->pluck('id'))->whereNull('school_learners.left_at')
            ->selectRaw('schools.province, count(distinct school_learners.learner_profile_id) as n')->groupBy('schools.province')->pluck('n', 'province');
        $known = (int) $rows->sum();
        $out = [];
        foreach ($rows as $p => $n) {
            $out[] = ['label' => (string) ($names[$p] ?? $p), 'value' => $fmt((int) $n)];
        }
        $out[] = ['label' => 'Not known', 'value' => $fmt($learners->count() - $known)];

        return $out;
    }
}
