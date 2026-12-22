<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A lesson with a Lumora teacher (Sprint 17).
 *
 * @property int $id
 * @property string $uuid
 * @property string $kind
 * @property int $teacher_profile_id
 * @property int $learner_profile_id
 * @property ?int $booked_by_user_id
 * @property ?int $payer_user_id
 * @property ?int $subject_id
 * @property ?string $focus mentoring (Sprint 20B)
 * @property Carbon $starts_at
 * @property int $minutes
 * @property int $price_cents
 * @property int $commission_percent
 * @property string $status
 * @property ?string $note
 * @property ?string $lum_summary
 * @property ?string $approval_uuid
 * @property ?Carbon $hold_expires_at
 * @property bool $paid
 * @property ?int $cancelled_by_user_id
 * @property ?string $cancel_reason
 * @property ?Carbon $cancelled_at
 * @property ?Carbon $learner_joined_at
 * @property ?Carbon $teacher_joined_at
 * @property ?Carbon $ended_at
 * @property ?string $room
 * @property ?string $recording_url
 * @property ?string $egress_id
 * @property ?string $recording_key
 * @property ?string $recording_status
 * @property ?Carbon $dispute_until
 * @property ?Carbon $disputed_at
 * @property ?string $dispute_reason
 * @property ?Carbon $released_at
 * @property-read TeacherProfile $teacher
 * @property-read LearnerProfile $learner
 * @property-read ?Subject $subject
 * @property-read ?LessonNote $notes
 * @property-read ?User $payer
 */
class Lesson extends Model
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
        return ['starts_at' => 'datetime', 'hold_expires_at' => 'datetime', 'paid' => 'boolean', 'cancelled_at' => 'datetime', 'learner_joined_at' => 'datetime',
            'teacher_joined_at' => 'datetime', 'ended_at' => 'datetime', 'dispute_until' => 'datetime', 'disputed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }

    /** @return BelongsTo<TeacherProfile, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_profile_id');
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }

    /** @return HasOne<LessonNote, $this> */
    public function notes(): HasOne
    {
        return $this->hasOne(LessonNote::class);
    }

    /** What the session is about: the subject, or the mentoring focus (Sprint 20B). */
    public function topicLabel(): string
    {
        return $this->kind === 'mentoring' ? 'Mentoring'.($this->focus !== null && $this->focus !== '' ? ': '.$this->focus : '') : (string) $this->subject?->name;
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }
}
