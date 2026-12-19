<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A generated discovery picture (Sprint 7B, S7-5), tagged for balance.
 *
 * @property int $id
 * @property string $uuid
 * @property string $path
 * @property string $prompt
 * @property array<string, string> $tags
 * @property string $provider
 * @property string $licence
 * @property string $status
 * @property array<string, mixed>|null $checks
 */
final class DiscoveryImage extends Model
{
    use HasUuids;

    protected $fillable = ['path', 'prompt', 'tags', 'provider', 'licence', 'status', 'checks'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'checks' => 'array'];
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

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
