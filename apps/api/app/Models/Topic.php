<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property string $uuid
 * @property int $grade_id
 * @property int $subject_id
 * @property int $term
 * @property int $sequence
 * @property string $title
 * @property string $status
 * @property int|null $curriculum_version_id
 * @property int|null $weeks
 * @property int $weight
 * @property string|null $summary
 * @property string|null $caps_reference
 * @property-read Grade $grade
 * @property-read Subject $subject
 * @property-read CurriculumVersion|null $version
 * @property-read Pivot|null $pivot
 */
class Topic extends Model
{
    use HasUuids;

    protected $fillable = ['grade_id', 'subject_id', 'curriculum_version_id', 'term', 'sequence', 'weeks', 'weight', 'title', 'summary', 'caps_reference', 'status'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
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

    /** @return BelongsTo<CurriculumVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CurriculumVersion::class, 'curriculum_version_id');
    }

    /** @return HasMany<Outcome, $this> */
    public function outcomes(): HasMany
    {
        return $this->hasMany(Outcome::class)->orderBy('sort');
    }

    /**
     * Topics this one builds on (may be in lower grades).
     *
     * @return BelongsToMany<Topic, $this, Pivot>
     */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'topic_prerequisites', 'topic_id', 'requires_topic_id')->withPivot('strength');
    }

    /**
     * Only topics in active curriculum versions.
     *
     * @param  Builder<Topic>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereHas('version', fn ($v) => $v->where('status', 'active'));
    }
}
