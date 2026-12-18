<?php

declare(strict_types=1);

namespace App\Domain\Billing;

enum SubscriptionStatus: string
{
    /** Checkout started; not paid yet. */
    case Pending = 'pending';
    case Active = 'active';
    /** A renewal failed; access continues until grace_until. */
    case PastDue = 'past_due';
    /** Will not renew; access continues until current_period_end. */
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
