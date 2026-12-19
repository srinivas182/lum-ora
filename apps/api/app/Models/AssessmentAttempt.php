<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A topic check (5 questions, every plan) or topic test (Premium and Platinum).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int $topic_id
 * @property int|null $test_blueprint_id
 * @property string $kind
 * @property string $language
 * @property string $status
 * @property list<int> $items
 * @property int $position
 * @property string|null $score
 * @property array<string, mixed>|null $result
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property-read Topic $topic
 */
final class AssessmentAttempt extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'result' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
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
