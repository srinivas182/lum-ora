<?php

declare(strict_types=1);

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\OneOffCheckout;

/**
 * A gateway that can take a single payment (Sprint 17B: lesson wallet
 * top-ups). Its webhook events carry `meta.topup_id` for these payments.
 */
interface OneOffGateway
{
    public function oneOff(OneOffCheckout $checkout): CheckoutRedirect;
}
