<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A learner's portfolio entry (Sprint 9 records challenges; Sprint 10 adds
 * projects, badges, milestones and the screens).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property string $kind
 * @property string $ref
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property ?array<string, mixed> $snapshot
 */
class PortfolioItem extends Model
{
    use HasUuids;

    protected $fillable = ['learner_profile_id', 'kind', 'ref', 'title', 'summary', 'snapshot'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['title' => 'array', 'summary' => 'array', 'snapshot' => 'array'];
    }
}
