<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One question or task in a discovery activity (Sprint 7B).
 *
 * @property int $id
 * @property int $discovery_activity_id
 * @property int $position
 * @property string $kind choice | ability
 * @property array<string, string> $prompt
 * @property int|null $difficulty
 * @property int|null $discovery_image_id
 */
final class DiscoveryItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['discovery_activity_id', 'position', 'kind', 'prompt', 'difficulty', 'discovery_image_id'];

    protected function casts(): array
    {
        return ['prompt' => 'array', 'position' => 'integer', 'difficulty' => 'integer'];
    }

    /** @return HasMany<DiscoveryOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(DiscoveryOption::class)->orderBy('position');
    }

    /** @return BelongsTo<DiscoveryActivity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(DiscoveryActivity::class, 'discovery_activity_id');
    }

    /** @return BelongsTo<DiscoveryImage, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(DiscoveryImage::class, 'discovery_image_id');
    }
}
