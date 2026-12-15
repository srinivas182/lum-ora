<?php

use Database\Seeders\CurriculumSeeder;

it('serves app metadata with the three worlds', function () {
    $this->getJson('/api/v1/meta')
        ->assertOk()
        ->assertJsonPath('data.name', 'Lumora')
        ->assertJsonPath('data.worlds.1.name', 'Sunrise Trail')
        ->assertJsonCount(3, 'data.worlds');
});

it('lists phases with their grades', function () {
    $this->seed(CurriculumSeeder::class);
    $this->getJson('/api/v1/curriculum/phases')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('data.4.code', 'fet')
        ->assertJsonPath('data.4.grades.2.code', '12');
});

it('lists the subjects of a grade', function () {
    $this->seed(CurriculumSeeder::class);
    $this->getJson('/api/v1/curriculum/grades/6/subjects')
        ->assertOk()
        ->assertJsonFragment(['code' => 'NST', 'name' => 'Natural Sciences and Technology', 'compulsory' => true]);
});

it('returns 404 for an unknown grade', function () {
    $this->getJson('/api/v1/curriculum/grades/13/subjects')->assertNotFound();
});

it('rate limits the public API', function () {
    $this->getJson('/api/v1/meta')->assertHeader('X-RateLimit-Limit', '120');
});
