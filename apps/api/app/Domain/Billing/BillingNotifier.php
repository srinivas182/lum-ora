<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Models\User;
use App\Support\PhoneNumber;
use Throwable;

/**
 * Tells the paying parent about billing: email when they have one, otherwise
 * SMS to a South African number. A failed notice never breaks billing.
 */
final class BillingNotifier
{
    public function __construct(private readonly MessageRouter $router) {}

    public function send(?User $payer, string $subject, string $text, string $purpose): void
    {
        if ($payer === null) {
            return;
        }

        try {
            if ($payer->email !== null && $this->router->available(IntegrationCategory::Email)) {
                $this->router->send(new OutboundMessage(IntegrationCategory::Email, $payer->email, $text."\n\nLumora", $purpose, $subject));
            } elseif ($payer->phone !== null && PhoneNumber::isSouthAfrican($payer->phone) && $this->router->available(IntegrationCategory::Sms)) {
                $this->router->send(new OutboundMessage(IntegrationCategory::Sms, $payer->phone, mb_substr("Lumora: {$text}", 0, 300), $purpose));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
