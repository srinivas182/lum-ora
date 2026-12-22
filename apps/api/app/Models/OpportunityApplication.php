<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's application for job shadowing or an internship (Sprint 21B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $opportunity_id
 * @property int $learner_profile_id
 * @property string $motivation
 * @property array<string, mixed>|null $cv
 * @property string $status
 * @property ?string $approval_uuid
 * @property ?string $host_note
 * @property ?string $offer_note
 * @property ?Carbon $sent_at
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 * @property-read Opportunity $opportunity
 * @property-read LearnerProfile $learner
 */
class OpportunityApplication extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return ['cv' => 'array', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
