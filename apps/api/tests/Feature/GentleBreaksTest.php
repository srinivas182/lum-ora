<?php

use App\Domain\Platform\PlatformSettings;
use App\Models\LearnerProfile;

beforeEach(function () {
    seedRoles();
    $this->parent = parentUser();
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
});

it('gives each world its break time from HQ, and lets the parent change or switch it off', function () {
    $little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id]);
    $rising = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    $future = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id]);
    $list = collect($this->getJson('/api/v1/learners', $this->guardian)->assertOk()->json('data'))->keyBy('uuid');
    expect($list[$little->uuid]['break_every'])->toBe(15)->and($list[$rising->uuid]['break_every'])->toBe(25)->and($list[$future->uuid]['break_every'])->toBe(40);

    app(PlatformSettings::class)->set('break_minutes_little', 20);
    $this->putJson("/api/v1/learners/{$little->uuid}/controls", ['break_minutes' => 7], $this->guardian)->assertUnprocessable();
    $this->putJson("/api/v1/learners/{$little->uuid}/controls", ['break_minutes' => 0], $this->guardian)->assertOk();
    $this->getJson("/api/v1/learners/{$little->uuid}/dashboard", $this->guardian)->assertJsonPath('data.controls.break_minutes', 0)->assertJsonPath('data.controls.break_default', 20)->assertJsonPath('data.controls.now.break_every', 0);
    $this->putJson("/api/v1/learners/{$little->uuid}/controls", ['break_minutes' => null], $this->guardian)->assertOk();
    $this->getJson("/api/v1/learners/{$little->uuid}/dashboard", $this->guardian)->assertJsonPath('data.controls.now.break_every', 20);

    // A child's own session can't change it.
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$little->uuid])->plainTextToken];
    $this->putJson("/api/v1/learners/{$little->uuid}/controls", ['break_minutes' => 60], $child)->assertForbidden();
});
