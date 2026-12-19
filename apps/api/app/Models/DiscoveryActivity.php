<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A discovery activity (Sprint 7B, spec §4.2).
 *
 * @property int $id
 * @property string $uuid
 * @property string $world
 * @property string $kind
 * @property string|null $focus
 * @property string|null $setting
 * @property array<string, string> $title
 * @property array<string, string> $intro
 * @property int $minutes
 * @property string $status
 * @property string $source
 * @property array<string, mixed>|null $checks
 * @property int $version
 * @property Carbon|null $published_at
 */
final class DiscoveryActivity extends Model
{
    use HasUuids;

    public const WORLDS = ['little', 'rising', 'future'];

    public const KINDS = ['picture_choice', 'play', 'scenario', 'ability', 'day_in'];

    public const SETTINGS = ['township', 'rural', 'city', 'coastal'];

    protected $fillable = ['world', 'kind', 'focus', 'setting', 'title', 'intro', 'minutes', 'status', 'source', 'checks', 'version', 'published_at'];

    protected function casts(): array
    {
        return ['title' => 'array', 'intro' => 'array', 'checks' => 'array', 'published_at' => 'datetime', 'minutes' => 'integer', 'version' => 'integer'];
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

    /** @return HasMany<DiscoveryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DiscoveryItem::class)->orderBy('position');
    }

    public function text(string $field, string $language): string
    {
        /** @var array<string, string> $all */
        $all = $this->{$field};

        return (string) ($all[$language] ?? $all['en'] ?? '');
    }
}
