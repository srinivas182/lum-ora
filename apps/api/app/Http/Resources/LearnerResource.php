<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Avatar\AvatarService;
use App\Domain\Billing\EntitlementService;
use App\Domain\Family\LearningTime;
use App\Models\LearnerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A learner as the apps see it. The world is always computed from the date
 * of birth, so the birthday switch needs no stored state.
 *
 * @mixin LearnerProfile
 */
final class LearnerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'first_name' => $this->first_name,
            'display_name' => $this->display_name ?? $this->first_name,
            'date_of_birth' => $this->date_of_birth->toDateString(),
            'age' => $this->age(),
            'help_now_allowed' => (bool) $this->help_now_allowed,
            'world' => $this->world()->toArray(),
            'grade' => $this->whenLoaded('grade', fn () => $this->grade?->only(['code', 'name'])),
            'home_language' => $this->home_language,
            // Sprint 24A: the voice language the learner chose (null = follow the screen language).
            'voice_language' => $this->voice_language,
            // Sprint 11B: minutes of learning before a gentle break (0 = off).
            'break_every' => app(LearningTime::class)->breakEvery($this->resource),
            'onboarded' => $this->onboarded_at !== null,
            'avatar' => app(AvatarService::class)->choice($this->resource),
            'avatar_set' => $this->avatar !== null,
            'has_own_login' => $this->user_id !== null,
            'can_have_own_login' => $this->age() >= LearnerProfile::OWN_LOGIN_MIN_AGE,
            'entitlements' => app(EntitlementService::class)->for($this->resource),
        ];
    }
}
