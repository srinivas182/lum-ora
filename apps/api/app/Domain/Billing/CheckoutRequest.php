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
        /** Prepaid gateways: months paid for at once (1 for monthly subscriptions). */
        public int $months = 1,
        /** Sprint 23B: a family plan's own name ("Lumora Premium family plan (2 children)"). */
        public ?string $label = null,
    ) {}

    /** "Lumora Premium for Thabo" (gateways show this on their page and statements). */
    public function itemName(): string
    {
        $months = $this->months > 1 ? " ({$this->months} months)" : '';
        if ($this->label !== null) {
            return mb_substr($this->label.$months, 0, 100);
        }

        return mb_substr("Lumora {$this->plan->name} for {$this->learner->first_name}{$months}", 0, 100);
    }
}
