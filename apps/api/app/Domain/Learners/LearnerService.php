<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Consent\ConsentSource;
use App\Domain\Platform\PlatformSettings;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\ParentInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, edits, closes and restores learner profiles. Only a guardian
 * creates profiles; consent is recorded in the same transaction, and the
 * required "account" consent must be given.
 */
final class LearnerService
{
    public function __construct(private readonly ConsentLedger $consents, private readonly PlatformSettings $settings) {}

    /**
     * @param  array{first_name: string, date_of_birth: string, grade_code?: string|null, home_language?: string|null, consents: array<string, bool>, confirm_duplicate?: bool, invitation?: ParentInvitation|null}  $data
     *
     * @throws ValidationException|DuplicateLearner
     */
    public function create(User $guardian, array $data, ?Request $request = null): LearnerProfile
    {
        $dob = $this->validDateOfBirth($data['date_of_birth']);

        if (empty($data['consents'][ConsentPurpose::Account->value])) {
            throw ValidationException::withMessages(['consents.account' => 'A parent or guardian must agree to create the profile.']);
        }

        $max = $this->settings->int('max_learners_per_guardian');
        if ($guardian->learners()->count() >= $max) {
            throw ValidationException::withMessages(['first_name' => "You can add up to {$max} children. Contact support if you need more."]);
        }

        $firstName = trim($data['first_name']);
        if (empty($data['confirm_duplicate']) && $guardian->learners()->whereRaw('lower(first_name) = ?', [mb_strtolower($firstName)])->whereDate('date_of_birth', $dob)->exists()) {
            throw new DuplicateLearner($firstName);
        }

        return DB::transaction(function () use ($guardian, $data, $dob, $firstName, $request): LearnerProfile {
            $learner = LearnerProfile::create([
                'guardian_user_id' => $guardian->id,
                'first_name' => $firstName,
                'date_of_birth' => $dob->toDateString(),
                'grade_id' => $this->gradeId($data['grade_code'] ?? null),
                'home_language' => $data['home_language'] ?? 'en',
                'status' => 'active',
            ]);

            foreach (ConsentPurpose::cases() as $purpose) {
                $this->consents->record($learner, $guardian, $purpose, (bool) ($data['consents'][$purpose->value] ?? false), $request, ConsentSource::SignUp);
            }

            $invitation = $data['invitation'] ?? null;
            if ($invitation instanceof ParentInvitation) {
                $invitation->forceFill(['accepted_by_user_id' => $guardian->id, 'learner_profile_id' => $learner->id, 'accepted_at' => now()])->save();
            }

            activity('learner')->performedOn($learner)->causedBy($guardian)
                ->withProperties(['world' => $learner->world()->value, 'from_invitation' => $invitation !== null])
                ->event('created')->log('Learner profile created');

            return $learner;
        });
    }

    /**
     * @param  array{first_name?: string, display_name?: string|null, date_of_birth?: string, grade_code?: string|null, home_language?: string|null}  $data
     */
    public function update(LearnerProfile $learner, User $by, array $data): LearnerProfile
    {
        $changes = [];
        if (isset($data['first_name'])) {
            $changes['first_name'] = trim($data['first_name']);
        }
        if (array_key_exists('display_name', $data)) {
            $changes['display_name'] = $data['display_name'] !== null ? trim($data['display_name']) : null;
        }
        if (isset($data['date_of_birth'])) {
            $changes['date_of_birth'] = $this->validDateOfBirth($data['date_of_birth'])->toDateString();
        }
        if (array_key_exists('grade_code', $data)) {
            $changes['grade_id'] = $this->gradeId($data['grade_code']);
        }
        if (isset($data['home_language'])) {
            $changes['home_language'] = $data['home_language'];
        }

        $learner->fill($changes)->save();

        // Learners under 13 can never keep their own login.
        if ($learner->user_id !== null && $learner->age() < LearnerProfile::OWN_LOGIN_MIN_AGE) {
            app(TeenLoginService::class)->revoke($learner, $by);
        }

        activity('learner')->performedOn($learner)->causedBy($by)
            ->withProperties(['fields' => array_keys($changes)])->event('updated')->log('Learner profile updated');

        return $learner;
    }

    /** Withdrawing the required consent closes the profile; it can be restored for 30 days. */
    public function close(LearnerProfile $learner, User $by, ?Request $request = null): void
    {
        DB::transaction(function () use ($learner, $by, $request): void {
            $this->consents->record($learner, $learner->guardian, ConsentPurpose::Account, false, $request, ConsentSource::Close, $by);
            if ($learner->user_id !== null) {
                app(TeenLoginService::class)->revoke($learner, $by);
            }
            $learner->forceFill(['status' => 'closed'])->save();
            $learner->delete();

            activity('learner')->performedOn($learner)->causedBy($by)->event('closed')
                ->log('Learner profile closed; permanent deletion after '.LearnerProfile::RESTORE_DAYS.' days');
        });
    }

    public function restore(LearnerProfile $learner, User $by, ?Request $request = null): LearnerProfile
    {
        if ($learner->deleted_at === null || $learner->deleted_at->lt(now()->subDays(LearnerProfile::RESTORE_DAYS))) {
            throw ValidationException::withMessages(['learner' => 'This profile can no longer be restored.']);
        }

        DB::transaction(function () use ($learner, $by, $request): void {
            $learner->restore();
            $learner->forceFill(['status' => 'active'])->save();
            $this->consents->record($learner, $learner->guardian, ConsentPurpose::Account, true, $request, ConsentSource::Centre, $by);
            activity('learner')->performedOn($learner)->causedBy($by)->event('restored')->log('Learner profile restored');
        });

        return $learner;
    }

    /** @throws ValidationException */
    public function validDateOfBirth(string $value): Carbon
    {
        try {
            $dob = Carbon::createFromFormat('Y-m-d', $value)?->startOfDay();
        } catch (\Throwable) {
            $dob = null;
        }

        if ($dob === null || $dob->isFuture()) {
            throw ValidationException::withMessages(['date_of_birth' => 'Enter a valid date of birth.']);
        }

        $age = (int) $dob->diffInYears(Carbon::today());
        if ($age < LearnerProfile::MIN_AGE || $age > LearnerProfile::MAX_AGE) {
            throw ValidationException::withMessages(['date_of_birth' => 'Lumora is for children and teenagers aged 1 to 18.']);
        }

        return $dob;
    }

    private function gradeId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }

        return Grade::query()->where('code', $code)->value('id')
            ?? throw ValidationException::withMessages(['grade_code' => 'Choose a grade from the list.']);
    }
}
