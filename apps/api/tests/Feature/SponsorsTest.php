<?php

use App\Domain\Platform\PlatformSettings;
use App\Domain\Sponsors\Sponsors;
use App\Domain\Talks\CareerTalks;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    seedRoles();
    $this->seed(CurriculumSeeder::class);
    [$this->talk] = app(CareerTalks::class)->save(null, ['title' => 'Building bridges', 'about' => 'Engineering.', 'speaker_name' => 'Thandi', 'careers' => [], 'age_from' => 10, 'age_to' => 18,
        'starts_at' => now()->addDay(), 'minutes' => 45, 'capacity' => 100, 'status' => 'scheduled'], User::factory()->create());
    [$this->admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($this->admin, $secret);
});

it('adds a sponsor with a logo, sponsors a talk, invoices with VAT and marks it paid', function () {
    app(PlatformSettings::class)->setText('vat_number', '4123456789');
    $this->post('/hq/sponsors', ['name' => 'BuildCo', 'website' => 'https://buildco.example', 'contact_email' => 'csr@buildco.example', 'address' => '1 Main Rd, Sandton', 'logo' => UploadedFile::fake()->image('logo.png', 400, 200)])
        ->assertSessionHasNoErrors();
    $s = Sponsor::query()->sole();
    $this->get("/sponsors/{$s->uuid}/logo")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->post("/hq/sponsors/{$s->uuid}/sponsorships", ['kind' => 'talk', 'ref' => $this->talk->uuid, 'amount' => '11500'])->assertSessionHasNoErrors();
    $this->post("/hq/sponsors/{$s->uuid}/sponsorships", ['kind' => 'talk', 'ref' => $this->talk->uuid, 'amount' => '100'])->assertSessionHasErrors('ref');
    $sp = Sponsorship::query()->sole();
    expect(app(CareerTalks::class)->view($this->talk)['sponsor']['name'])->toBe('BuildCo');

    $this->get("/hq/sponsorships/{$sp->uuid}/invoice")->assertSessionHasErrors('invoice');
    $this->put("/hq/sponsorships/{$sp->uuid}", ['action' => 'invoice'])->assertSessionHasNoErrors();
    $sp->refresh();
    expect($sp->invoice_number)->toBe('INV-'.now('Africa/Johannesburg')->format('Y').'-0001')->and($sp->vat_cents)->toBe(150000)->and($sp->status)->toBe('invoiced');
    $pdf = $this->get("/hq/sponsorships/{$sp->uuid}/invoice")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect($pdf)->toStartWith('%PDF')->toContain('TAX INVOICE');
    $this->put("/hq/sponsorships/{$sp->uuid}", ['action' => 'paid'])->assertSessionHasNoErrors();
    $this->put("/hq/sponsorships/{$sp->uuid}", ['action' => 'cancel'])->assertSessionHasErrors('invoice');
    $this->get('/hq/sponsors')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Sponsors')->has('sponsors', 1)->where('totals.paid', 1150000));
});

it('reports counts only, hiding anything below 5', function () {
    $s = app(Sponsors::class)->save(null, ['name' => 'BuildCo'], null, $this->admin);
    $sp = app(Sponsors::class)->sponsor($s, ['kind' => 'talk', 'ref' => $this->talk->uuid, 'amount' => 5000], $this->admin);
    $parent = parentUser();
    foreach (range(1, 6) as $i) {
        $l = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $parent->id, 'grade_id' => Grade::where('code', '10')->value('id')]);
        app(CareerTalks::class)->register($l, $this->talk, $parent, false);
    }
    $r = app(Sponsors::class)->report($sp);
    $f = collect($r['figures'])->pluck('value', 'label');
    expect($f['Registered'])->toBe('6')->and($f['Joined live'])->toBe('0')->and(collect($r['ages'])->pluck('value', 'label')['13–15'])->toBe('6');
    $this->talk->registrations()->limit(3)->update(['status' => 'cancelled']);
    expect(collect(app(Sponsors::class)->report($sp)['figures'])->pluck('value', 'label')['Registered'])->toBe('fewer than 5');
    $csv = $this->get("/hq/sponsorships/{$sp->uuid}/report?format=csv")->assertOk()->getContent();
    expect($csv)->toContain('fewer than 5')->not->toContain($parent->email);
    expect($this->get("/hq/sponsorships/{$sp->uuid}/report")->assertOk()->getContent())->toStartWith('%PDF');
});

it('keeps sponsors to HQ admins and hides inactive sponsors from learners', function () {
    $s = app(Sponsors::class)->save(null, ['name' => 'BuildCo'], null, $this->admin);
    app(Sponsors::class)->sponsor($s, ['kind' => 'talk', 'ref' => $this->talk->uuid, 'amount' => 5000], $this->admin);
    $s->forceFill(['status' => 'inactive'])->save();
    expect(app(CareerTalks::class)->view($this->talk)['sponsor'])->toBeNull();
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs(parentUser(), 'web')->get('/hq/sponsors')->assertRedirect();
});
