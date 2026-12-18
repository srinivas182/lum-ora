<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\OtpChannel;
use App\Domain\Identity\OtpPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $destination_hash
 * @property string $destination
 * @property string $destination_masked
 * @property OtpPurpose $purpose
 * @property OtpChannel $channel
 * @property string|null $code_hash
 * @property int $attempts
 * @property int $max_attempts
 * @property int $send_count
 * @property Carbon|null $last_sent_at
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property Carbon|null $locked_at
 * @property string|null $verification_token_hash
 * @property Carbon|null $verification_expires_at
 * @property Carbon|null $verification_used_at
 * @property int|null $last_message_log_id
 * @property string|null $ip_address
 * @property Carbon $created_at
 */
class OtpChallenge extends Model
{
    use HasUuids, MassPrunable;

    protected $guarded = [];

    /** Nothing secret ever leaves the server. */
    protected $hidden = ['destination', 'destination_hash', 'code_hash', 'verification_token_hash'];

    protected function casts(): array
    {
        return [
            'destination' => 'encrypted',
            'purpose' => OtpPurpose::class,
            'channel' => OtpChannel::class,
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'locked_at' => 'datetime',
            'verification_expires_at' => 'datetime',
            'verification_used_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(30));
    }
}
