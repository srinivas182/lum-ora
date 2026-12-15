<?php

use App\Models\Grade;
use App\Models\Phase;
use App\Models\Subject;
use Database\Seeders\CurriculumSeeder;

beforeEach(fn () => $this->seed(CurriculumSeeder::class));

it('seeds every phase and grade from Early Years to Grade 12', function () {
    expect(Phase::orderBy('sort')->pluck('code')->all())->toBe(['early_years', 'foundation', 'intermediate', 'senior', 'fet'])
        ->and(Grade::orderBy('sort')->pluck('code')->all())->toBe(['EY1', 'EY2', 'EY3', 'EY4', 'R', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12']);
});

it('gives every grade its subjects', function () {
    Grade::with('subjects')->get()->each(fn (Grade $g) => expect($g->subjects)->not->toBeEmpty("Grade {$g->code} has no subjects"));
});

it('offers all 12 official languages at Home Language level from Grade R', function () {
    $languages = Grade::where('code', 'R')->first()->subjects()->where('language_level', 'HL')->pluck('language');
    expect($languages)->toHaveCount(12)->toContain('zu', 'xh', 'af', 'sasl');
});

it('makes Life Orientation compulsory in the FET phase and Physical Sciences optional', function () {
    $g12 = Grade::where('code', '12')->first();
    $pivot = fn (string $code) => (bool) $g12->subjects()->where('code', $code)->first()->pivot->is_compulsory;
    expect($pivot('LO'))->toBeTrue()->and($pivot('PHYS_SCI'))->toBeFalse();
});

it('is idempotent', function () {
    $counts = [Subject::count(), Grade::count()];
    $this->seed(CurriculumSeeder::class);
    expect([Subject::count(), Grade::count()])->toBe($counts);
});
