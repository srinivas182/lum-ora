<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer to a discovery item, with the strength signals it carries.
 *
 * @property int $id
 * @property int $discovery_item_id
 * @property int $position
 * @property array<string, string> $label
 * @property string|null $icon
 * @property int|null $discovery_image_id
 * @property list<array{area: string, kind: string, value: float|int}> $signals
 * @property bool $correct
 * @property int|null $group
 */
final class DiscoveryOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['discovery_item_id', 'position', 'label', 'icon', 'discovery_image_id', 'signals', 'correct', 'group'];

    protected function casts(): array
    {
        return ['label' => 'array', 'signals' => 'array', 'correct' => 'boolean', 'position' => 'integer', 'group' => 'integer'];
    }

    /** @return BelongsTo<DiscoveryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(DiscoveryItem::class, 'discovery_item_id');
    }

    /** @return BelongsTo<DiscoveryImage, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(DiscoveryImage::class, 'discovery_image_id');
    }
}
