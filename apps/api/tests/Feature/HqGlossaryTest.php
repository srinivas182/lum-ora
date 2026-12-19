<?php

use App\Domain\Integrations\IntegrationManager;
use App\Jobs\BuildGlossary;
use App\Models\Subject;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

it('lets content editors build the glossary, choose how terms show, and withdraw terms; reviewers cannot', function () {
    seedRoles();
    $this->seed(CurriculumSeeder::class);
    Queue::fake();
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk'], true);
    $maths = Subject::where('code', 'MATH')->first();
    $id = DB::table('glossary_terms')->insertGetId(['subject_id' => $maths->id, 'term' => 'numerator', 'language' => 'zu', 'translation' => 'inombolo engenhla', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->post('/hq/content/glossary', ['subject_id' => $maths->id, 'action' => 'build'])->assertSessionHasNoErrors();
    Queue::assertPushed(BuildGlossary::class, fn (BuildGlossary $j) => $j->subjectId === $maths->id && $j->language === 'zu');
    $this->post('/hq/content/glossary', ['subject_id' => $maths->id, 'action' => 'translate_terms']);
    expect((bool) DB::table('subjects')->where('id', $maths->id)->value('keep_english_terms'))->toBeFalse();
    $this->post("/hq/content/glossary/{$id}/withdraw");
    expect(DB::table('glossary_terms')->where('id', $id)->value('status'))->toBe('withdrawn');
    $this->post('/hq/sign-out');

    [$reviewer, $s2] = staffWith2fa('content_reviewer', 'reviewer@lumora.co.za');
    signInHq($reviewer, $s2);
    $this->post('/hq/content/glossary', ['subject_id' => $maths->id, 'action' => 'build'])->assertForbidden();
});
