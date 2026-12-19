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
 * @property int $subject_id
 * @property int $grade_id
 * @property string $language
 * @property string $status
 * @property array<string, mixed> $state
 * @property int|null $start_topic_id
 * @property int|null $secure_topic_id
 * @property list<array{topic_id: int, level: int, confidence: float}>|null $gaps
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property-read Subject $subject
 */
final class PlacementSession extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['state' => 'array', 'gaps' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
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

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
