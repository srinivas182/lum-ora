<?php

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Models\Consent;
use App\Models\LearnerProfile;

it('keeps every decision and uses the latest one', function () {
    $learner = LearnerProfile::factory()->create();
    $ledger = app(ConsentLedger::class);

    $ledger->record($learner, $learner->guardian, ConsentPurpose::AiTutor, true);
    expect($ledger->isGranted($learner, ConsentPurpose::AiTutor))->toBeTrue();

    $this->travel(1)->minutes();
    $ledger->record($learner, $learner->guardian, ConsentPurpose::AiTutor, false);

    expect($ledger->isGranted($learner, ConsentPurpose::AiTutor))->toBeFalse()
        ->and(Consent::where('learner_profile_id', $learner->id)->count())->toBe(2)
        ->and($ledger->current($learner))->toMatchArray(['ai_tutor' => false, 'account' => false]);
});

it('refuses to change or delete consent records', function () {
    $learner = LearnerProfile::factory()->create();
    $consent = app(ConsentLedger::class)->record($learner, $learner->guardian, ConsentPurpose::Account, true);

    expect(fn () => $consent->update(['granted' => false]))->toThrow(LogicException::class)
        ->and(fn () => $consent->delete())->toThrow(LogicException::class);
});

it('records the policy version', function () {
    $learner = LearnerProfile::factory()->create();
    $consent = app(ConsentLedger::class)->record($learner, $learner->guardian, ConsentPurpose::Account, true);
    expect($consent->policy_version)->toBe(ConsentLedger::POLICY_VERSION);
});
