<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One learner's run through a career simulation (Sprint 13B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int $career_simulation_id
 * @property int $scene
 * @property array<int, int>|null $choices
 * @property array<int, list<array<string, mixed>>>|null $turns
 * @property ?string $reflection
 * @property bool $flagged
 * @property ?Carbon $reviewed_at
 * @property ?Carbon $finished_at
 * @property-read LearnerProfile $learner
 * @property-read CareerSimulation $simulation
 */
class SimulationRun extends Model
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
        return ['choices' => 'array', 'turns' => 'array', 'flagged' => 'boolean', 'reviewed_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }

    /** @return BelongsTo<CareerSimulation, $this> */
    public function simulation(): BelongsTo
    {
        return $this->belongsTo(CareerSimulation::class, 'career_simulation_id');
    }
}
