<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $subscription_id
 * @property int $amount_cents
 * @property int $vat_cents
 * @property int $refunded_cents
 * @property string $status
 * @property string $gateway
 * @property string|null $gateway_payment_id
 * @property string|null $receipt_number
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property-read Subscription $subscription
 */
class Payment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
