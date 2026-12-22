<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Lumora competition (Sprint 19C).
 *
 * @property int $id
 * @property string $uuid
 * @property array<string, string> $title
 * @property array<string, string> $brief
 * @property string $engine
 * @property ?int $challenge_id
 * @property int $age_from
 * @property int $age_to
 * @property list<string>|null $grades
 * @property Carbon $opens_at
 * @property Carbon $closes_at
 * @property Carbon $judging_closes_at
 * @property array<string, string> $prize
 * @property array<string, string> $rules
 * @property list<array{key: string, label: array<string, string>, weight: int}> $rubric
 * @property string $status
 * @property ?Carbon $results_published_at
 * @property-read ?Challenge $challenge
 */
class Competition extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return ['title' => 'array', 'brief' => 'array', 'grades' => 'array', 'prize' => 'array', 'rules' => 'array', 'rubric' => 'array',
            'opens_at' => 'datetime', 'closes_at' => 'datetime', 'judging_closes_at' => 'datetime', 'results_published_at' => 'datetime'];
    }

    /** @return BelongsTo<Challenge, $this> */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /** @return HasMany<CompetitionEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(CompetitionEntry::class);
    }
}
