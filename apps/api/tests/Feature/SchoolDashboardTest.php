<?php

use App\Domain\Access\Role;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Schools\SchoolHub;
use App\Models\ContentItem;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $hq = User::factory()->create(['email' => 'hq@lumora.co.za']);
    $hq->assignRole('hq_admin');
    $this->hub = app(SchoolHub::class);
    $member = fn ($school, string $email, Role $role): User => $this->hub->accept($this->hub->findOpenInvitation(basename($this->hub->invite($school, $email, $role, $hq)['url'])), 'Ms '.strtok($email, '@'), 'a-strong-passphrase-1');
    $g7 = Grade::where('code', '7')->value('id');
    $this->school = $this->hub->createSchool(['name' => 'Sunrise Primary', 'seats' => 30, 'licence_ends_on' => now()->addYear()->toDateString()], $hq);
    $this->admin = $member($this->school, 'principal@sunrise.co.za', Role::SchoolAdmin);
    $this->educator = $member($this->school, 'teacher@sunrise.co.za', Role::SchoolEducator);
    $this->other = $member($this->school, 'other@sunrise.co.za', Role::SchoolEducator);
    $this->class = $this->hub->saveClass($this->school, null, 'Grade 7B', $g7, $this->educator->id, $this->admin);

    $this->parent = parentUser();
    $this->amy = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Amy', 'grade_id' => $g7, 'onboarded_at' => now()]);
    $this->ben = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'first_name' => '=Ben', 'grade_id' => $g7, 'onboarded_at' => now()]);
    foreach ([$this->amy, $this->ben] as $l) {
        $this->hub->link($l, $this->class->code, $this->parent);
    }
    // Amy learns and struggles with one topic in 3 others; Ben hasn't learned for 7 days.
    DB::table('learning_days')->insert(['learner_profile_id' => $this->amy->id, 'date' => now('Africa/Johannesburg')->toDateString(), 'items' => 10, 'seconds' => 900, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('learning_days')->insert(['learner_profile_id' => $this->ben->id, 'date' => now('Africa/Johannesburg')->subDays(12)->toDateString(), 'items' => 5, 'seconds' => 300, 'created_at' => now(), 'updated_at' => now()]);
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '7')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Integers\n1,Exponents\n2,Fractions"), 'csv', null, null);
    $topics = Topic::query()->where('grade_id', $g7)->orderBy('id')->limit(3)->get();
    foreach ($topics as $t) {
        $item = ContentItem::create(['topic_id' => $t->id, 'type' => 'practice_item', 'difficulty' => 2, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
        $version = $item->versions()->create(['number' => 1, 'body' => ['question' => 'x'], 'created_at' => now()]);
        foreach (range(1, 4) as $i) {
            DB::table('assessment_responses')->insert(['learner_profile_id' => $this->amy->id, 'topic_id' => $t->id, 'content_item_id' => $item->id, 'content_version_id' => $version->id,
                'difficulty' => 2, 'response' => '{}', 'correct' => $i === 1, 'partial' => 0, 'answered_at' => now()->subDays(2)]);
        }
    }
    DB::table('topic_mastery')->insert(['learner_profile_id' => $this->amy->id, 'topic_id' => $topics[0]->id, 'level' => 'practising', 'created_at' => now(), 'updated_at' => now()]);
    $this->view = "/school/classes/{$this->class->uuid}/view";
});

it('shows the educator their class with engagement, weak topics and flags', function () {
    $this->actingAs($this->educator)->get($this->view)->assertOk()->assertInertia(fn ($page) => $page->component('school/ClassView')
        ->where('view.summary.learners', 2)->where('view.summary.active_7', 1)->where('view.summary.flagged', 2)
        ->where('view.learners.1.name', 'Amy')->where('view.learners.1.minutes_7', 15)->where('view.learners.1.weak', 3)->where('view.learners.1.flags', ['struggling'])->where('view.learners.1.practising', 1)
        ->where('view.learners.0.flags', ['inactive'])
        ->has('view.weak_topics', 3)->where('view.weak_topics.0.learners', 1));
    $this->actingAs($this->educator)->get("/school/classes/{$this->class->uuid}/learners/{$this->amy->uuid}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('school/LearnerView')->where('view.learner.first_name', 'Amy')->missing('view.lum')->missing('view.controls')->missing('view.approvals'));
    expect(DB::table('activity_log')->where('event', 'school_learner_viewed')->exists())->toBeTrue();
});

it('exports a CSV of the class view, safe for spreadsheets', function () {
    $csv = (string) $this->actingAs($this->admin)->get("/school/classes/{$this->class->uuid}/export.csv")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
    $lines = array_map(fn (string $l): array => str_getcsv($l, escape: ''), array_values(array_filter(explode("\n", $csv))));
    expect($lines[0][0])->toBe('Learner')->and(count($lines))->toBe(3)->and($lines[1][0])->toBe("'=Ben")->and($lines[2][11])->toBe('struggling');
});

it('keeps classes private to their educator and school, and drops learners without consent', function () {
    $this->actingAs($this->other)->get($this->view)->assertNotFound();
    $this->actingAs($this->other)->get("/school/classes/{$this->class->uuid}/export.csv")->assertNotFound();
    $this->actingAs($this->admin)->get($this->view)->assertOk();
    $this->actingAs($this->educator)->get("/school/classes/{$this->class->uuid}/learners/".LearnerProfile::factory()->create()->uuid)->assertNotFound();

    app(ConsentLedger::class)->record($this->amy, $this->parent, ConsentPurpose::SchoolSharing, false);
    $this->actingAs($this->educator)->get($this->view)->assertInertia(fn ($page) => $page->where('view.summary.learners', 1));
    $this->actingAs($this->educator)->get("/school/classes/{$this->class->uuid}/learners/{$this->amy->uuid}")->assertNotFound();
});
