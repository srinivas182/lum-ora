<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A university or university of technology (Sprint 13A).
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property ?string $short_name
 * @property string $type
 * @property ?string $province
 * @property ?string $website
 * @property ?array<string, mixed> $aps_rules
 * @property ?Carbon $aps_rules_verified_at
 * @property bool $active
 */
class Institution extends Model
{
    protected $fillable = ['slug', 'name', 'short_name', 'type', 'province', 'website', 'aps_method', 'aps_rules', 'active'];

    protected function casts(): array
    {
        return ['aps_method' => 'array', 'aps_rules' => 'array', 'aps_rules_verified_at' => 'datetime', 'active' => 'boolean'];
    }

    /** @return HasMany<Programme, $this> */
    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class);
    }
}
