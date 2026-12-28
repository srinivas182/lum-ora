<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\EntitlementCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed>|null $family_prices
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $description
 * @property int $price_cents
 * @property int|null $pending_price_cents
 * @property Carbon|null $pending_price_effective_at
 * @property string $interval
 * @property bool $is_free
 * @property bool $active
 * @property int $sort
 * @property array<string, bool|int|null> $entitlements
 * @property string|null $apple_product_id
 * @property string|null $google_product_id
 */
class Plan extends Model
{
    public const STANDARD = 'standard';

    protected $fillable = ['key', 'name', 'description', 'price_cents', 'pending_price_cents', 'pending_price_effective_at', 'interval', 'is_free', 'active', 'sort', 'entitlements', 'apple_product_id', 'google_product_id'];

    protected function casts(): array
    {
        return [
            'entitlements' => 'array',
            'family_prices' => 'array',
            'is_free' => 'boolean',
            'active' => 'boolean',
            'pending_price_effective_at' => 'datetime',
        ];
    }

    /**
     * The free plan every learner falls back to. If the row has not been
     * seeded yet, the built-in definition is used (never fails a request).
     */
    public static function standard(): self
    {
        return self::query()->where('key', self::STANDARD)->first()
            ?? new self(['key' => self::STANDARD, 'name' => 'Standard', 'description' => '', 'price_cents' => 0, 'is_free' => true, 'active' => true, 'sort' => 1, 'interval' => 'month', 'entitlements' => EntitlementCatalog::DEFAULTS[self::STANDARD]]);
    }

    /** "R47.99" or "Free". */
    public function priceDisplay(?int $cents = null): string
    {
        $cents ??= $this->price_cents;

        return $this->is_free || $cents === 0 ? 'Free' : 'R'.number_format($cents / 100, 2, '.', ' ');
    }

    /**
     * Public description of the plan. The mobile app gets no prices: plans are
     * not sold in the app until in-app purchase arrives (Sprint 2 spec, D1).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(bool $withPrice = true): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'price_cents' => $withPrice ? $this->price_cents : null,
            'price_display' => $withPrice ? $this->priceDisplay() : null,
            'interval' => $this->interval,
            'is_free' => $this->is_free,
            'features' => array_map(fn (string $key): array => [
                'key' => $key,
                'label' => EntitlementCatalog::FEATURES[$key]['label'],
                'value' => $this->entitlements[$key] ?? null,
                'display' => EntitlementCatalog::display($key, $this->entitlements[$key] ?? null),
            ], array_keys(EntitlementCatalog::FEATURES)),
        ];
    }

    /** Sprint 23B: the monthly family price for 2 or 3 children, or null when HQ hasn't set one. */
    public function familyPrice(int $children): ?int
    {
        $prices = (array) ($this->family_prices ?? []);
        $v = array_key_exists((string) $children, $prices) ? $prices[(string) $children] : null;

        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }
}
