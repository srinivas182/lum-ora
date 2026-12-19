<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $skill_id
 * @property int $number
 * @property array<string, string> $name
 */
class SkillLevel extends Model
{
    protected $fillable = ['skill_id', 'number', 'name'];

    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** @return HasMany<Challenge, $this> */
    public function challenges(): HasMany
    {
        return $this->hasMany(Challenge::class)->orderBy('position');
    }
}
