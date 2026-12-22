<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One learner's entry in a competition (Sprint 19C). Judges only ever see its anonymous code.
 *
 * @property int $id
 * @property string $uuid
 * @property int $competition_id
 * @property int $learner_profile_id
 * @property string $code
 * @property array<array-key, mixed>|null $design
 * @property string $status
 * @property ?string $approval_uuid
 * @property ?Carbon $submitted_at
 * @property ?string $score
 * @property ?int $rank
 * @property ?string $award
 * @property-read Competition $competition
 * @property-read LearnerProfile $learner
 */
class CompetitionEntry extends Model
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
        return ['design' => 'array', 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
