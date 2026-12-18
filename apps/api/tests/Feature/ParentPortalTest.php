<?php

use App\Models\LearnerProfile;
use App\Models\User;
use Database\Seeders\ConsentTextSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    enableMessaging();
});

it('shows the branded sign-in and the stepped sign-up', function () {
    $this->seed([CurriculumSeeder::class, ConsentTextSeeder::class]);

    $this->get('/sign-in')->assertOk()->assertInertia(fn ($page) => $page->component('auth/SignIn'));
    $this->get('/sign-up')->assertOk()->assertInertia(fn ($page) => $page->component('auth/SignUp')
        ->has('grades', 17)->has('consents', 6)->where('consents.0.purpose', 'account')->where('languages.zu', 'isiZulu'));
    $this->get('/forgot-password')->assertOk();
});

it('signs a parent up on the web, then adds children through the API with the session cookie', function () {
    $token = verifiedToken('0821234567', 'sign_up');

    $this->postJson('/session/register', ['verification_token' => $token, 'name' => 'Nomsa', 'accept_terms' => true])->assertCreated();
    $this->assertAuthenticated();

    $this->postJson('/api/v1/learners', [
        'first_name' => 'Lwazi', 'date_of_birth' => now()->subYears(6)->toDateString(), 'consents' => ['account' => true],
    ], ['Referer' => config('app.url')])->assertCreated()->assertJsonPath('data.world.key', 'little');

    $this->get('/parent')->assertOk()->assertInertia(fn ($page) => $page->component('parent/Home')->has('account.learners', 1));
});

it('signs a parent in on the web with a code or a password', function () {
    parentUser(['phone' => '+27821234567', 'email' => 'nomsa@example.co.za', 'password' => 'a-strong-passphrase']);

    $code = verifiedToken('0821234567', 'sign_in');
    $this->postJson('/session', ['verification_token' => $code])->assertOk()->assertJson(['redirect' => '/parent']);
    $this->post('/sign-out')->assertRedirect('/sign-in');

    $this->postJson('/session', ['identifier' => 'nomsa@example.co.za', 'password' => 'a-strong-passphrase'])->assertOk();
    $this->assertAuthenticated();
});

it('signs teens in on the website to their own world, not the parent portal', function () {
    $parent = parentUser();
    $teen = User::factory()->create(['phone' => '+27831112222']);
    $teen->assignRole('learner');
    LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'user_id' => $teen->id, 'date_of_birth' => now()->subYears(15)->toDateString()]);

    $code = verifiedToken('0831112222', 'sign_in');
    $this->postJson('/session', ['verification_token' => $code])->assertOk()->assertJsonPath('redirect', '/learn');
    $this->get('/learn')->assertRedirect('/learn/home');
    $this->get('/learn/home')->assertOk()->assertInertia(fn ($page) => $page->component('learn/Home')->where('ownLogin', true));
    $this->get('/parent')->assertForbidden();
});

it('protects parent pages and other families’ children', function () {
    $this->get('/parent')->assertRedirect('/sign-in');

    $parent = parentUser();
    $other = LearnerProfile::factory()->create();
    $this->actingAs($parent)->get("/parent/children/{$other->uuid}")->assertForbidden();
});

it('signs parents out after two hours without activity', function () {
    $parent = parentUser();
    $this->actingAs($parent)->get('/parent')->assertOk();

    $this->travel(121)->minutes();
    $this->get('/parent')->assertRedirect('/sign-in');
});

it('sends a teen-start invitation link to the sign-up page with the child pre-filled', function () {
    $this->seed([CurriculumSeeder::class, ConsentTextSeeder::class]);
    $this->postJson('/api/v1/parent-invitations', ['first_name' => 'Amahle', 'date_of_birth' => now()->subYears(15)->toDateString(), 'parent_destination' => '0845556666'])->assertCreated();
    preg_match('#/join/([A-Za-z0-9]{40})#', collect(Http::recorded())->last()[0]['body'], $m);

    $this->get('/join/'.$m[1])->assertRedirect('/sign-up?invite='.$m[1]);
    $this->get('/sign-up?invite='.$m[1])->assertInertia(fn ($page) => $page->where('invitation.first_name', 'Amahle'));
});
