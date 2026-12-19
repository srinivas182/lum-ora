<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A Spark Card question for parents of children aged 1–7 (Sprint 7D).
 *
 * @property int $id
 * @property string $uuid
 * @property string $area
 * @property string $icon
 * @property array<string, string> $prompt
 * @property array<string, string> $noticed
 * @property int $min_age
 * @property int $max_age
 * @property string $status
 * @property string $source
 * @property array<string, mixed>|null $checks
 */
final class SparkCard extends Model
{
    use HasUuids;

    protected $fillable = ['area', 'icon', 'prompt', 'noticed', 'min_age', 'max_age', 'status', 'source', 'checks'];

    protected function casts(): array
    {
        return ['prompt' => 'array', 'noticed' => 'array', 'checks' => 'array', 'min_age' => 'integer', 'max_age' => 'integer'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function question(string $name, string $language): string
    {
        return str_replace('{name}', $name, (string) ($this->prompt[$language] ?? $this->prompt['en']));
    }
}
