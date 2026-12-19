<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A typical study route into a career (Sprint 8B): university, uot, tvet,
 * learnership, apprenticeship or short_course, with its NQF level.
 *
 * @property int $id
 * @property int $career_id
 * @property string $route
 * @property int $nqf
 * @property array<string, string> $description
 * @property ?string $duration
 * @property int $position
 */
class CareerPath extends Model
{
    public $timestamps = false;

    public const ROUTES = ['university', 'uot', 'tvet', 'learnership', 'apprenticeship', 'short_course'];

    protected $fillable = ['career_id', 'route', 'nqf', 'description', 'duration', 'position'];

    protected function casts(): array
    {
        return ['description' => 'array'];
    }

    /** @return BelongsTo<Career, $this> */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }
}
