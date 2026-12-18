<?php

declare(strict_types=1);

namespace App\Domain\Billing;

/** Where a subscription was bought (Sprint 2 spec, D1). */
enum SubscriptionSource: string
{
    case Web = 'web';
    case Apple = 'apple';
    case Google = 'google';
    /** Given by HQ (pilots, goodwill); audited with a reason. */
    case HqGrant = 'hq_grant';
}
