<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's go at a discovery activity (Sprint 7B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int $discovery_activity_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
final class DiscoveryAttempt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['learner_profile_id', 'discovery_activity_id', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<DiscoveryActivity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(DiscoveryActivity::class, 'discovery_activity_id');
    }
}
