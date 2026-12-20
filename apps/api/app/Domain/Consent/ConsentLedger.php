<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Domain\Platform\PlatformSettings;
use App\Domain\Schools\SchoolHub;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * POPIA consent per learner and purpose. The ledger is append-only: every
 * decision is a new row and the latest row wins.
 *
 * When a new policy version is published, optional consents given under the
 * old version stay valid for the HQ grace period (default 90 days) so nothing
 * switches off overnight; the parent sees a re-consent banner meanwhile.
 */
final class ConsentLedger
{
    public const POLICY_VERSION = '2026-12';

    public function __construct(private readonly PlatformSettings $settings) {}

    public function record(
        LearnerProfile $learner,
        User $guardian,
        ConsentPurpose $purpose,
        bool $granted,
        ?Request $request = null,
        ConsentSource $source = ConsentSource::SignUp,
        ?User $changedBy = null,
    ): Consent {
        $consent = Consent::create([
            'learner_profile_id' => $learner->id,
            'guardian_user_id' => $guardian->id,
            'changed_by_user_id' => ($changedBy ?? $guardian)->id,
            'purpose' => $purpose,
            'policy_version' => self::POLICY_VERSION,
            'granted' => $granted,
            'channel' => self::channel($request),
            'source' => $source->value,
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);

        activity('consent')->performedOn($learner)->causedBy($changedBy ?? $guardian)
            ->withProperties(['purpose' => $purpose->value, 'granted' => $granted, 'source' => $source->value, 'policy_version' => self::POLICY_VERSION])
            ->event('consent_changed')->log(($granted ? 'Consent given: ' : 'Consent withdrawn: ').$purpose->value);

        // Sprint 10D: withdrawing school sharing ends the School Hub link straight away.
        if ($purpose === ConsentPurpose::SchoolSharing && ! $granted) {
            app(SchoolHub::class)->leave($learner, $changedBy ?? $guardian, 'consent_withdrawn');
        }

        return $consent;
    }

    public function isGranted(LearnerProfile $learner, ConsentPurpose $purpose): bool
    {
        $latest = $this->latest($learner, $purpose);
        if ($latest === null || ! $latest->granted) {
            return false;
        }

        if ($latest->policy_version === self::POLICY_VERSION || $purpose->isRequired()) {
            return true;
        }

        // Granted under an older policy: valid during the grace period only.
        $published = ConsentText::query()->where('policy_version', self::POLICY_VERSION)->whereNotNull('published_at')->min('published_at');

        return $published === null || now()->lessThan(Carbon::parse($published)->addDays($this->settings->int('reconsent_grace_days')));
    }

    /** @return array<string, bool> */
    public function current(LearnerProfile $learner): array
    {
        $state = [];
        foreach (ConsentPurpose::cases() as $purpose) {
            $state[$purpose->value] = $this->isGranted($learner, $purpose);
        }

        return $state;
    }

    /** True when any decision on record was made under an older policy version. */
    public function needsReconsent(LearnerProfile $learner): bool
    {
        foreach (ConsentPurpose::cases() as $purpose) {
            $latest = $this->latest($learner, $purpose);
            if ($latest !== null && $latest->granted && $latest->policy_version !== self::POLICY_VERSION) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<int, Consent> */
    public function history(LearnerProfile $learner): Collection
    {
        return Consent::query()
            ->with('changedBy:id,name')
            ->where('learner_profile_id', $learner->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get();
    }

    public function latest(LearnerProfile $learner, ConsentPurpose $purpose): ?Consent
    {
        return Consent::query()
            ->where('learner_profile_id', $learner->id)
            ->where('purpose', $purpose->value)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
    }

    /** "app" when the learner app sends X-Lumora-Client: app; otherwise "web". */
    public static function channel(?Request $request): string
    {
        return $request?->header('X-Lumora-Client') === 'app' ? 'app' : 'web';
    }
}
