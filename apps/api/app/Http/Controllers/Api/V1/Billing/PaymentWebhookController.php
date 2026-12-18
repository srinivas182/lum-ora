<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\BillingService;
use App\Domain\Billing\Gateways;
use App\Domain\Billing\InvalidWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PayFast ITN and Paystack webhooks. Nothing is trusted until the gateway
 * class has verified it; each event is applied once.
 */
final class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, Gateways $gateways, BillingService $billing): Response
    {
        abort_unless(array_key_exists($gateway, Gateways::SUBSCRIPTION_GATEWAYS), 404);

        try {
            $events = $gateways->get($gateway)->events($request);
        } catch (InvalidWebhook $e) {
            activity('security')->withProperties(['gateway' => $gateway, 'ip' => $request->ip(), 'why' => $e->getMessage()])
                ->event('webhook_rejected')->log('Payment notification rejected');

            return response('', 400);
        }

        // Keep what billing needs; drop names, emails and card details.
        $payload = $gateway === 'paystack' ? (array) $request->json()->all() : $request->post();
        unset($payload['signature'], $payload['email_address'], $payload['name_first'], $payload['name_last']);
        if (isset($payload['data']) && is_array($payload['data'])) {
            unset($payload['data']['customer'], $payload['data']['authorization'], $payload['data']['email_token']);
        }
        $billing->handle($gateway, $events, $payload);

        return response('', 200);
    }
}
