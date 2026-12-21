<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\User;

/** A single payment (Sprint 17B): a lesson wallet top-up. */
final readonly class OneOffCheckout
{
    public function __construct(
        public int $topupId,
        public User $payer,
        public int $amountCents,
        public string $description,
        public string $returnUrl,
        public string $cancelUrl,
    ) {}

    public function reference(): string
    {
        return 'lum-top-'.$this->topupId.'-'.now()->format('YmdHis');
    }
}
