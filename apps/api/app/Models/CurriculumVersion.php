<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One version of the topic list for a subject in a grade. Exactly one version
 * per subject and grade is active; learner history keeps the topics it was
 * recorded against when a newer version is activated.
 *
 * @property int $id
 * @property int $grade_id
 * @property int $subject_id
 * @property string $label
 * @property string $status
 * @property string $source
 * @property string|null $source_file
 * @property array<string, mixed>|null $checks
 * @property int|null $created_by_user_id
 * @property Carbon|null $activated_at
 * @property Carbon $created_at
 * @property-read Grade $grade
 * @property-read Subject $subject
 */
final class CurriculumVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'activated_at' => 'datetime'];
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return HasMany<Topic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class)->orderBy('term')->orderBy('sequence');
    }
}
