<?php

use App\Models\Career;
use App\Models\Opportunity;
use App\Models\Partner;
use App\Models\PartnerDocument;
use App\Models\PartnerSupervisor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    Career::query()->create(['slug' => 'civil-engineer', 'title' => 'Civil engineer', 'status' => 'published']);
});

function pdf(string $n = 'doc'): UploadedFile
{
    return UploadedFile::fake()->create("{$n}.pdf", 100, 'application/pdf');
}

function listingData(array $over = []): array
{
    return $over + ['type' => 'job_shadowing', 'title' => 'A week with our engineers', 'description' => 'Join our roads team on site visits and in the design office. You will see how a bridge is planned.',
        'careers' => ['civil-engineer'], 'min_age' => 15, 'max_age' => 18, 'grades' => [], 'virtual' => false, 'province' => 'GP', 'town' => 'Johannesburg', 'address' => '1 Main Road, Braamfontein',
        'flexible' => false, 'starts_on' => now()->addDays(30)->toDateString(), 'ends_on' => now()->addDays(34)->toDateString(), 'days' => 5, 'day_start' => '08:00', 'day_end' => '15:00', 'places' => 3,
        'closes_on' => now()->addDays(20)->toDateString(), 'bring' => 'Closed shoes'];
}

it('signs a partner up, vets documents and supervisors in HQ, then publishes a checked listing', function () {
    enableMessaging();
    $token = verifiedToken('host@roads.co.za', 'sign_up');
    $this->postJson('/session/register', ['verification_token' => $token, 'name' => 'Nomsa Dube', 'password' => 'Str0ng-pass-word!', 'accept_terms' => true, 'role' => 'host'])->assertCreated()->assertJsonPath('redirect', '/host');
    $u = User::query()->where('email', 'host@roads.co.za')->sole();
    expect($u->hasRole('host'))->toBeTrue();
    $this->get('/host')->assertOk()->assertInertia(fn ($p) => $p->component('host/Portal')->where('partner.status', 'draft')->has('partner.missing'));

    $this->put('/host/profile', ['name' => 'Joburg Roads', 'type' => 'government', 'province' => 'GP', 'town' => 'Johannesburg'])->assertSessionHasNoErrors();
    foreach (['registration', 'address', 'safety_agreement'] as $k) {
        $this->post("/host/documents/{$k}", ['file' => pdf($k)])->assertSessionHasNoErrors();
    }
    $this->post('/host/submit')->assertSessionHasErrors('submit'); // no supervisor yet
    $this->post('/host/supervisors', ['name' => 'Sipho Khumalo', 'job_title' => 'Senior engineer', 'work_phone' => '011 555 0101'])->assertSessionHasNoErrors();
    $s = PartnerSupervisor::query()->sole();
    foreach (['id_document', 'police_clearance'] as $k) {
        $this->post("/host/documents/{$k}", ['file' => pdf($k), 'supervisor_id' => $s->id])->assertSessionHasNoErrors();
    }
    $this->post('/host/documents/nonsense', ['file' => pdf()])->assertNotFound();
    // Listings wait until the partner is approved.
    $this->post('/host/listings', listingData())->assertSessionHasErrors('listing');
    $this->post('/host/submit')->assertSessionHasNoErrors();
    $p = Partner::query()->sole();
    expect($p->status)->toBe('submitted');
    $this->put('/host/profile', ['name' => 'Changed', 'type' => 'company', 'province' => 'GP', 'town' => 'X'])->assertSessionHasErrors('partner');

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    $this->flushSession();
    signInHq($admin, $secret);
    $this->get("/hq/partners?p={$p->uuid}")->assertOk()->assertInertia(fn ($pg) => $pg->component('hq/Partners')->has('partners', 1)->where('current.name', 'Joburg Roads')->has('current.supervisors', 1));
    $this->put("/hq/partners/{$p->uuid}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
    $this->put("/hq/partners/supervisors/{$s->id}", ['status' => 'approved'])->assertSessionHasErrors('supervisor');
    $doc = PartnerDocument::query()->first();
    $this->get("/hq/partners/documents/{$doc->id}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    foreach (PartnerDocument::query()->get() as $d) {
        $this->put("/hq/partners/documents/{$d->id}", ['status' => 'accepted'])->assertSessionHasNoErrors();
    }
    $this->put("/hq/partners/supervisors/{$s->id}", ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->put("/hq/partners/{$p->uuid}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($p->refresh()->status)->toBe('approved');
    expect(DB::table('notifications')->where('user_id', $u->id)->where('channel', 'in_app')->latest('id')->value('title'))->toBe('You’re approved to host on Lumora');

    // Safety rules on listings.
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->actingAs($u, 'web');
    $this->post('/host/listings', listingData(['min_age' => 12, 'partner_supervisor_id' => $s->id]))->assertSessionHasErrors('min_age');
    $this->post('/host/listings', listingData(['day_end' => '19:00', 'partner_supervisor_id' => $s->id]))->assertSessionHasErrors('day_start');
    $this->post('/host/listings', listingData(['days' => 12, 'partner_supervisor_id' => $s->id]))->assertSessionHasErrors('days');
    $this->post('/host/listings', listingData(['closes_on' => now()->addDays(40)->toDateString(), 'partner_supervisor_id' => $s->id]))->assertSessionHasErrors('closes_on');
    $this->post('/host/listings', listingData(['partner_supervisor_id' => 999]))->assertSessionHasErrors('partner_supervisor_id');
    $this->post('/host/listings', listingData(['partner_supervisor_id' => $s->id, 'send' => true]))->assertSessionHasNoErrors();
    $o = Opportunity::query()->sole();
    expect($o->status)->toBe('in_review')->and($o->organisation)->toBe('Joburg Roads');

    app('auth')->forgetGuards();
    $this->flushSession();
    $this->travel(2)->minutes(); // a fresh two-factor code
    signInHq($admin, $secret);
    $this->get('/hq/partners')->assertInertia(fn ($pg) => $pg->has('listings', 1));
    $this->put("/hq/partners/listings/{$o->uuid}", ['decision' => 'changes'])->assertSessionHasErrors('note');
    $this->put("/hq/partners/listings/{$o->uuid}", ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect($o->refresh()->status)->toBe('published');

    // Suspending a partner closes its listings.
    $this->put("/hq/partners/{$p->uuid}/decision", ['decision' => 'suspend', 'note' => 'Complaint under review'])->assertSessionHasNoErrors();
    expect($o->refresh()->status)->toBe('closed');
});

it('adds colleagues and keeps other roles out of the host portal', function () {
    $owner = User::factory()->create();
    $owner->assignRole('host');
    $this->actingAs($owner, 'web')->post('/host/people', ['email' => 'colleague@roads.co.za', 'name' => 'Ayanda'])->assertSessionHasNoErrors();
    $c = User::query()->where('email', 'colleague@roads.co.za')->sole();
    expect($c->hasRole('host'))->toBeTrue()->and(Partner::query()->sole()->users()->count())->toBe(2);
    $parent = parentUser();
    $this->actingAs($owner, 'web')->post('/host/people', ['email' => $parent->email, 'name' => 'P'])->assertSessionHasErrors('email');
    app('auth')->forgetGuards();
    $this->actingAs($parent, 'web')->get('/host')->assertForbidden();
});
