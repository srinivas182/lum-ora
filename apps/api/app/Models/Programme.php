<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Programme extends Model
{
    protected $fillable = ['institution_id', 'name', 'qualification', 'nqf_level', 'min_aps', 'duration_years', 'source_url', 'requirements_year'];

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsToMany<Subject, $this> */
    public function requiredSubjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'programme_subject_requirements')->withPivot('min_level');
    }

    /** @return BelongsToMany<Career, $this> */
    public function careers(): BelongsToMany
    {
        return $this->belongsToMany(Career::class);
    }
}
