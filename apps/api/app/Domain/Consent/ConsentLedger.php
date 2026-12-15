<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Models\Consent;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Append-only POPIA consent ledger. Never updates or deletes rows: every
 * decision is a new entry, and the latest entry per purpose is the current state.
 */
final class ConsentLedger
{
    public const POLICY_VERSION = '2026-12';

    public function record(LearnerProfile $learner, User $guardian, ConsentPurpose $purpose, bool $granted, ?Request $request = null): Consent
    {
        return Consent::create([
            'learner_profile_id' => $learner->id,
            'guardian_user_id' => $guardian->id,
            'purpose' => $purpose,
            'policy_version' => self::POLICY_VERSION,
            'granted' => $granted,
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    public function isGranted(LearnerProfile $learner, ConsentPurpose $purpose): bool
    {
        $latest = Consent::query()
            ->where('learner_profile_id', $learner->id)
            ->where('purpose', $purpose->value)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        return $latest !== null && $latest->granted;
    }

    /** @return array<string, bool> purpose => granted */
    public function current(LearnerProfile $learner): array
    {
        $state = [];
        foreach (ConsentPurpose::cases() as $purpose) {
            $state[$purpose->value] = $this->isGranted($learner, $purpose);
        }

        return $state;
    }
}
