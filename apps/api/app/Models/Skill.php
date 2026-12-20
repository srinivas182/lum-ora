<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Workbench skill (Sprint 9), e.g. Engineering & Building.
 *
 * @property int $id
 * @property string $key
 * @property array<string, string> $name
 * @property array<string, string> $description
 * @property string $icon
 * @property string $colour
 * @property array<string, float> $areas
 * @property int $age_from
 * @property int $age_to
 * @property string $status
 * @property int $sort
 * @property string $source
 */
class Skill extends Model
{
    protected $fillable = ['key', 'name', 'description', 'icon', 'colour', 'areas', 'age_from', 'age_to', 'status', 'sort', 'source'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array', 'areas' => 'array'];
    }

    /** @return HasMany<SkillLevel, $this> */
    public function levels(): HasMany
    {
        return $this->hasMany(SkillLevel::class)->orderBy('number');
    }
}
