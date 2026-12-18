<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Delivery record for one message. Holds no body and only a masked destination.
 *
 * @property int $id
 * @property IntegrationCategory $category
 * @property string $provider_key
 * @property string $purpose
 * @property string $destination_masked
 * @property MessageStatus $status
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property int|null $fallback_of_id
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 */
class MessageLog extends Model
{
    use MassPrunable;

    protected $fillable = ['category', 'provider_key', 'purpose', 'destination_masked', 'status', 'provider_message_id', 'error', 'fallback_of_id', 'delivered_at'];

    protected function casts(): array
    {
        return [
            'category' => IntegrationCategory::class,
            'status' => MessageStatus::class,
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * Move forward only: a late "sent" never replaces "delivered". A failed
     * message can still move on, because the job retries it.
     */
    public function advanceTo(MessageStatus $status, ?string $error = null): void
    {
        if ($status !== MessageStatus::Failed && $this->status !== MessageStatus::Failed && $status->rank() <= $this->status->rank()) {
            return;
        }

        $this->forceFill([
            'status' => $status,
            'error' => $error !== null ? mb_substr($error, 0, 500) : $this->error,
            'delivered_at' => $status->reached() ? ($this->delivered_at ?? now()) : $this->delivered_at,
        ])->save();
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(180));
    }
}
