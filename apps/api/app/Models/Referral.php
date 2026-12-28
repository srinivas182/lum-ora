<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A family that joined with a referral or campaign code (Sprint 24B).
 *
 * @property int $id
 * @property int $referred_user_id
 * @property int|null $referrer_user_id
 * @property int|null $campaign_id
 * @property string $code
 * @property string $status
 * @property string|null $void_reason
 * @property int|null $payment_id
 * @property list<int>|null $grants
 * @property Carbon|null $converted_at
 * @property Carbon $created_at
 */
class Referral extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['grants' => 'array', 'converted_at' => 'datetime'];
    }
}
