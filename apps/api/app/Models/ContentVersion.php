<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $content_item_id
 * @property int $number
 * @property array<string, mixed> $body
 * @property string|null $prompt
 * @property string|null $provider
 * @property string|null $model
 * @property int $cost_micro_usd
 * @property int|null $created_by_user_id
 * @property Carbon $created_at
 * @property-read ContentItem $item
 */
final class ContentVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'array'];
    }

    /** @return BelongsTo<ContentItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }

    /** @return HasMany<ContentCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(ContentCheck::class);
    }
}
