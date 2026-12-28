<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A child on a family plan (Sprint 23B). Removed rows are kept as history.
 *
 * @property int $id
 * @property int $subscription_id
 * @property int $learner_profile_id
 * @property Carbon $added_at
 * @property Carbon|null $removed_at
 * @property-read Subscription $subscription
 * @property-read LearnerProfile $learner
 */
class FamilyPlanMember extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['added_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
