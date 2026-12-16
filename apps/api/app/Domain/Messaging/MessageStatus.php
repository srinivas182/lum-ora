<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

enum MessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    /** Delivered or read: the person has the message. */
    public function reached(): bool
    {
        return $this === self::Delivered || $this === self::Read;
    }

    /** Status order, so a late "sent" webhook never overwrites "delivered". */
    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Failed => 4,
        };
    }
}
