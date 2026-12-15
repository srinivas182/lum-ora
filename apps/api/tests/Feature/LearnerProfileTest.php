<?php

use App\Domain\Learners\AgeWorld;
use App\Models\LearnerProfile;

it('puts learners in the world for their age', function (int $age, AgeWorld $world) {
    expect(LearnerProfile::factory()->aged($age)->create()->world())->toBe($world);
})->with([[5, AgeWorld::Little], [11, AgeWorld::Rising], [16, AgeWorld::Future]]);

it('uses a public uuid route key and belongs to a guardian', function () {
    $learner = LearnerProfile::factory()->create();
    expect($learner->uuid)->toBeString()->toHaveLength(36)
        ->and($learner->getRouteKey())->toBe($learner->uuid)
        ->and($learner->guardian->learners->first()->is($learner))->toBeTrue();
});
