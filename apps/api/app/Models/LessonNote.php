<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Notes and next steps after a lesson or mentoring session (Sprint 20B, S20-6).
 *
 * @property int $id
 * @property int $lesson_id
 * @property ?int $author_user_id
 * @property string $summary
 * @property ?string $next_steps
 * @property list<array{type: string, ref: string}>|null $links
 * @property Carbon $editable_until
 * @property Carbon $created_at
 * @property-read Lesson $lesson
 */
class LessonNote extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['links' => 'array', 'editable_until' => 'datetime'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
