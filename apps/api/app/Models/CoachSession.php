<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int $topic_id
 * @property string $language
 * @property string $status
 * @property string $source
 * @property int $level_start
 * @property int $level_end
 * @property bool $explanation_seen
 * @property array<string, mixed> $state
 * @property array<string, mixed>|null $summary
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property-read Topic $topic
 */
final class CoachSession extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['state' => 'array', 'summary' => 'array', 'explanation_seen' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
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

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
