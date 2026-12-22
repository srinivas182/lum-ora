<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One sitting of a term test, timed test or matric mock (Sprint 18B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property string $kind
 * @property int $subject_id
 * @property ?int $exam_paper_id
 * @property ?int $term
 * @property string $title
 * @property string $language
 * @property int $minutes
 * @property list<array{id: int, marks: int, section: string, topic_id: int}> $items
 * @property int $position
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon $deadline_at
 * @property ?int $seconds_left_when_paused
 * @property bool $paused_once
 * @property ?Carbon $finished_at
 * @property ?string $marks_got
 * @property int $marks_total
 * @property ?string $score
 * @property array<string, mixed>|null $result
 * @property-read Subject $subject
 */
class ExamAttempt extends Model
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
        return ['items' => 'array', 'result' => 'array', 'started_at' => 'datetime', 'deadline_at' => 'datetime', 'finished_at' => 'datetime', 'paused_once' => 'boolean'];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
