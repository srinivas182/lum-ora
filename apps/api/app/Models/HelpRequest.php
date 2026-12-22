<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Help Now request (Sprint 18A): offered to on-duty teachers for 3 minutes.
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property ?int $requested_by_user_id
 * @property int $subject_id
 * @property string $question
 * @property ?string $lum_summary
 * @property string $status
 * @property ?int $lesson_id
 * @property Carbon $expires_at
 * @property ?Carbon $matched_at
 * @property-read LearnerProfile $learner
 * @property-read Subject $subject
 * @property-read ?Lesson $lesson
 */
class HelpRequest extends Model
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
        return ['expires_at' => 'datetime', 'matched_at' => 'datetime'];
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
