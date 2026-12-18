<?php

declare(strict_types=1);

namespace App\Domain\Billing;

/** A verified gateway notification, translated into Lumora's terms. */
final readonly class GatewayEvent
{
    public const PAYMENT_SUCCEEDED = 'payment_succeeded';

    public const PAYMENT_FAILED = 'payment_failed';

    public const SUBSCRIPTION_CANCELLED = 'subscription_cancelled';

    /** The gateway created its subscription (reference and renewal details to store). */
    public const SUBSCRIPTION_LINKED = 'subscription_linked';

    /** @param  array<string, mixed>  $meta  Gateway details to keep (tokens, codes). Never card numbers. */
    public function __construct(
        public string $type,
        public string $eventKey,
        public ?int $subscriptionId,
        public ?string $gatewayReference = null,
        public ?string $gatewayPaymentId = null,
        public int $amountCents = 0,
        public array $meta = [],
    ) {}
}
