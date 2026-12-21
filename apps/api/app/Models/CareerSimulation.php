<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day-in-the-job career simulation (Sprint 13B).
 *
 * @property int $id
 * @property string $key
 * @property ?int $career_id
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property list<string> $worlds
 * @property int $minutes
 * @property array<string, string> $outfit
 * @property list<array<string, mixed>> $scenes
 * @property string $status
 * @property string $source
 * @property int $sort
 * @property-read ?Career $career
 */
class CareerSimulation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'summary' => 'array', 'worlds' => 'array', 'outfit' => 'array', 'scenes' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /** @return BelongsTo<Career, $this> */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }
}
