<?php

use App\Domain\Family\Approvals;
use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Opportunity;
use App\Models\OpportunityApplication;
use App\Models\Partner;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    $civil = Career::query()->create(['slug' => 'civil-engineer', 'title' => 'Civil engineer', 'status' => 'published', 'strengths' => ['making', 'thinking']]);
    Career::query()->create(['slug' => 'chef', 'title' => 'Chef', 'status' => 'published', 'strengths' => ['creating']]);
    $this->host = User::factory()->create();
    $this->host->assignRole('host');
    $this->partner = Partner::query()->create(['name' => 'Joburg Roads', 'type' => 'government', 'province' => 'GP', 'town' => 'Johannesburg', 'status' => 'approved']);
    $this->partner->users()->attach($this->host->id, ['role' => 'owner']);
    $sup = $this->partner->supervisors()->create(['name' => 'Sipho Khumalo', 'job_title' => 'Engineer', 'work_phone' => '011 555 0101', 'status' => 'approved']);
    $base = ['partner_id' => $this->partner->id, 'partner_supervisor_id' => $sup->id, 'type' => 'job_shadowing', 'organisation' => 'Joburg Roads', 'description' => str_repeat('Learn a lot. ', 5),
        'min_age' => 14, 'max_age' => 18, 'province' => 'GP', 'town' => 'Johannesburg', 'address' => '1 Main Rd', 'starts_on' => now()->addDays(30), 'ends_on' => now()->addDays(32), 'days' => 3,
        'day_start' => '08:00', 'day_end' => '14:00', 'places' => 1, 'closes_on' => now()->addDays(20), 'status' => 'published'];
    $this->bridge = Opportunity::query()->create($base + ['title' => 'Bridge week', 'careers' => ['civil-engineer']]);
    $this->kitchen = Opportunity::query()->create($base + ['title' => 'Kitchen day', 'careers' => ['chef']]);
    Opportunity::query()->create(['title' => 'Older only', 'min_age' => 17, 'careers' => []] + $base);
    Opportunity::query()->create(['title' => 'Draft', 'status' => 'in_review', 'careers' => []] + $base);
    $this->parent = parentUser();
    $this->teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '7')->value('id'), 'onboarded_at' => now()]);
    DB::table('saved_careers')->insert(['learner_profile_id' => $this->teen->id, 'career_id' => $civil->id, 'created_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->kidH = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    $this->motivation = 'I want to see how engineers plan bridges because I love maths and building things.';
});

it('lists what a learner can apply for, best match first, from 14 only', function () {
    $r = $this->getJson("/api/v1/learners/{$this->teen->uuid}/opportunities", $this->teenH)->assertOk()->json('data');
    expect(collect($r['listings'])->pluck('title')->all())->toBe(['Bridge week', 'Kitchen day'])->and($r['listings'][0]['why_careers'])->toBe(['Civil engineer'])
        ->and($r['listings'][0])->not->toHaveKey('address');
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/opportunities", $this->kidH)->assertNotFound();
});

it('runs an application from the learner through the parent and the host to an accepted place', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/opportunities/{$this->bridge->uuid}/apply", ['motivation' => 'Short'], $this->teenH)->assertUnprocessable();
    $r = $this->postJson("/api/v1/learners/{$this->teen->uuid}/opportunities/{$this->bridge->uuid}/apply", ['motivation' => $this->motivation, 'share_cv' => true], $this->teenH)->assertCreated()->json('data');
    expect($r['status'])->toBe('awaiting_parent')->and($r['shared_cv'])->toBeTrue();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/opportunities/{$this->bridge->uuid}/apply", ['motivation' => $this->motivation], $this->teenH)->assertUnprocessable();
    $pending = app(Approvals::class)->pendingFor($this->parent);
    expect($pending[0]['summary'])->toContain('Joburg Roads will see first name, grade, province and the motivation and the Lumora CV, never contact details');
    // The host sees nothing until the parent says yes.
    $this->actingAs($this->host, 'web')->get('/host')->assertInertia(fn ($p) => $p->has('applications', 0));
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/approvals/'.$pending[0]['uuid'], ['decision' => 'approve'], $this->parentH)->assertOk();
    $a = OpportunityApplication::query()->sole();
    expect($a->status)->toBe('sent')->and($a->cv)->not->toHaveKey('contact_email');

    $this->actingAs($this->host, 'web')->get('/host')->assertInertia(fn ($p) => $p->has('applications', 1)->where('applications.0.first_name', $this->teen->first_name)->missing('applications.0.email'));
    $this->put("/host/applications/{$a->uuid}", ['decision' => 'shortlist'])->assertSessionHasNoErrors();
    $this->put("/host/applications/{$a->uuid}", ['decision' => 'offer'])->assertSessionHasErrors('note');
    $this->put("/host/applications/{$a->uuid}", ['decision' => 'offer', 'note' => 'Arrive 07:45 at reception, ask for Sipho.'])->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    // The learner sees the offer without details; the parent sees the address and supervisor.
    $mine = $this->getJson("/api/v1/learners/{$this->teen->uuid}/opportunities", $this->teenH)->json('data.applications.0');
    expect($mine['status'])->toBe('offered')->and($mine['details'])->toBeNull();
    $theirs = $this->getJson("/api/v1/learners/{$this->teen->uuid}/opportunities", $this->parentH)->json('data.applications.0.details');
    expect($theirs)->toMatchArray(['address' => '1 Main Rd', 'supervisor' => 'Sipho Khumalo', 'work_phone' => '011 555 0101', 'offer_note' => 'Arrive 07:45 at reception, ask for Sipho.']);
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/applications/{$a->uuid}/offer", ['accept' => true], $this->teenH)->assertForbidden();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/applications/{$a->uuid}/offer", ['accept' => true], $this->parentH)->assertOk()->assertJsonPath('data.status', 'accepted');
    expect(DB::table('notifications')->where('user_id', $this->host->id)->where('channel', 'in_app')->latest('id')->value('title'))->toContain('accepted a place');
});

it('lets a parent apply directly, limits offers to the places, and lets families withdraw', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/opportunities/{$this->kitchen->uuid}/apply", ['motivation' => $this->motivation], $this->parentH)->assertCreated()->assertJsonPath('data.status', 'sent');
    $other = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => parentUser(['email' => 'other@example.co.za', 'phone' => '+27829990000'])->id, 'onboarded_at' => now()]);
    $a1 = OpportunityApplication::query()->sole();
    $a2 = OpportunityApplication::query()->create(['opportunity_id' => $this->kitchen->id, 'learner_profile_id' => $other->id, 'motivation' => $this->motivation, 'status' => 'sent', 'sent_at' => now()]);
    $this->actingAs($this->host, 'web');
    $this->put("/host/applications/{$a1->uuid}", ['decision' => 'offer', 'note' => 'Come at 8.'])->assertSessionHasNoErrors();
    $this->put("/host/applications/{$a2->uuid}", ['decision' => 'offer', 'note' => 'Come at 8.'])->assertSessionHasErrors('decision');
    $this->put("/host/applications/{$a2->uuid}", ['decision' => 'not_selected', 'note' => 'We had one place.'])->assertSessionHasNoErrors();
    app('auth')->forgetGuards();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/applications/{$a1->uuid}/withdraw", [], $this->teenH)->assertOk()->assertJsonPath('data.status', 'withdrawn');
    // Another partner can't touch these applications.
    $stranger = User::factory()->create();
    $stranger->assignRole('host');
    Partner::query()->create(['name' => 'Other', 'type' => 'company', 'status' => 'approved'])->users()->attach($stranger->id, ['role' => 'owner']);
    $this->actingAs($stranger, 'web')->put("/host/applications/{$a2->uuid}", ['decision' => 'shortlist'])->assertNotFound();
});
