<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A study programme and its admission requirements (Sprint 13A).
 *
 * @property int $id
 * @property int $institution_id
 * @property string $name
 * @property ?string $faculty
 * @property string $qualification
 * @property ?int $nqf_level
 * @property ?int $min_aps
 * @property ?int $aps_maths_lit
 * @property ?int $duration_years
 * @property ?string $source_url
 * @property ?int $requirements_year
 * @property string $status
 * @property ?Carbon $verified_at
 * @property ?int $verified_by_user_id
 * @property ?string $notes
 * @property-read Institution $institution
 */
class Programme extends Model
{
    protected $fillable = ['institution_id', 'name', 'faculty', 'qualification', 'nqf_level', 'min_aps', 'aps_maths_lit', 'duration_years', 'source_url', 'requirements_year', 'notes'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsToMany<Subject, $this> */
    public function requiredSubjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'programme_subject_requirements')->withPivot('min_level', 'alt_group');
    }

    /** @return BelongsToMany<Career, $this> */
    public function careers(): BelongsToMany
    {
        return $this->belongsToMany(Career::class);
    }
}
