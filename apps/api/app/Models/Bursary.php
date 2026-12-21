<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bursary listing (Sprint 15).
 *
 * @property int $id
 * @property ?string $slug
 * @property string $name
 * @property string $provider
 * @property ?string $description
 * @property list<string>|null $fields
 * @property list<string>|null $provinces
 * @property list<string>|null $levels
 * @property list<string>|null $covers
 * @property ?string $requirements
 * @property ?Carbon $opens_on
 * @property ?Carbon $closes_on
 * @property bool $rolling
 * @property ?string $url
 * @property ?string $source_url
 * @property string $status
 * @property ?Carbon $verified_at
 * @property ?int $verified_by_user_id
 * @property ?string $notes
 */
class Bursary extends Model
{
    protected $fillable = ['name', 'provider', 'fields', 'requirements', 'opens_on', 'closes_on', 'url', 'status'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'provinces' => 'array', 'levels' => 'array', 'covers' => 'array', 'opens_on' => 'date', 'closes_on' => 'date', 'rolling' => 'boolean', 'verified_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
