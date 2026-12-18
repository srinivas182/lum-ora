<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/** Everything a gateway needs to start a monthly subscription checkout. */
final readonly class CheckoutRequest
{
    public function __construct(
        public Subscription $subscription,
        public Plan $plan,
        public User $payer,
        public LearnerProfile $learner,
        public int $amountCents,
        public string $returnUrl,
        public string $cancelUrl,
        public string $notifyUrl,
    ) {}

    /** "Lumora Premium for Thabo" (gateways show this on their page and statements). */
    public function itemName(): string
    {
        return mb_substr("Lumora {$this->plan->name} for {$this->learner->first_name}", 0, 100);
    }
}
