<?php

declare(strict_types=1);

namespace App\Domain\Billing;

/** A redirect to the gateway: a plain link (Paystack) or an auto-submitted form (PayFast). */
final readonly class CheckoutRedirect
{
    /** @param  array<string, string>  $fields */
    public function __construct(public string $url, public string $method = 'GET', public array $fields = []) {}

    /** @return array{url: string, method: string, fields: array<string, string>} */
    public function toArray(): array
    {
        return ['url' => $this->url, 'method' => $this->method, 'fields' => $this->fields];
    }
}
