<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One learner's paid (or granted) plan. A learner without one is on Standard.
 *
 * @property int $id
 * @property int $learner_profile_id
 * @property int|null $payer_user_id
 * @property int $plan_id
 * @property SubscriptionSource $source
 * @property string|null $gateway
 * @property string|null $gateway_reference
 * @property array<string, mixed>|null $gateway_meta
 * @property SubscriptionStatus $status
 * @property int $price_cents
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property bool $cancel_at_period_end
 * @property int|null $downgrade_to_plan_id
 * @property int|null $family_seats
 * @property Carbon|null $grace_until
 * @property string|null $grant_reason
 * @property int|null $granted_by_user_id
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property-read Plan $plan
 * @property-read LearnerProfile $learner
 * @property-read User|null $payer
 */
class Subscription extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source' => SubscriptionSource::class,
            'status' => SubscriptionStatus::class,
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_until' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'gateway_meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Any billing change refreshes the learner's cached entitlements.
        static::saved(fn (self $s) => EntitlementService::forgetSubscription($s));
        static::deleted(fn (self $s) => EntitlementService::forgetSubscription($s));
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    /**
     * Sprint 23B: the children on a family plan (current and past).
     *
     * @return HasMany<FamilyPlanMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(FamilyPlanMember::class);
    }

    public function isFamily(): bool
    {
        return $this->family_seats !== null;
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Gives access right now: active, in grace after a failed renewal, or cancelled but paid to the period end. */
    public function givesAccess(?Carbon $now = null): bool
    {
        $now ??= now();

        return match ($this->status) {
            SubscriptionStatus::Active => $this->current_period_end === null || $this->current_period_end->gt($now),
            SubscriptionStatus::PastDue => $this->grace_until !== null && $this->grace_until->gt($now),
            SubscriptionStatus::Cancelled => $this->current_period_end !== null && $this->current_period_end->gt($now),
            default => false,
        };
    }

    /** @param  Builder<self>  $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value, SubscriptionStatus::Cancelled->value]);
    }
}
