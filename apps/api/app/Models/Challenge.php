<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A build challenge (Sprint 9): a scene, allowed parts, tests and steps.
 *
 * @property int $id
 * @property string $uuid
 * @property int $skill_level_id
 * @property int $position
 * @property array<string, string> $title
 * @property array<string, string> $brief
 * @property array<string, mixed> $scene
 * @property list<array<string, mixed>> $parts
 * @property list<array<string, mixed>> $tests
 * @property list<array<string, mixed>> $steps
 * @property ?list<array<string, mixed>> $start
 * @property ?list<array<string, mixed>> $solution
 * @property ?list<string> $model_ids
 * @property int $minutes
 * @property string $status
 * @property int $version
 * @property string $source
 */
class Challenge extends Model
{
    use HasUuids;

    protected $fillable = ['skill_level_id', 'position', 'title', 'brief', 'scene', 'parts', 'tests', 'steps', 'start', 'solution', 'model_ids', 'minutes', 'status', 'version', 'source'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['title' => 'array', 'brief' => 'array', 'scene' => 'array', 'parts' => 'array', 'tests' => 'array', 'steps' => 'array', 'start' => 'array', 'solution' => 'array', 'model_ids' => 'array'];
    }

    /** @return BelongsTo<SkillLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(SkillLevel::class, 'skill_level_id');
    }
}
