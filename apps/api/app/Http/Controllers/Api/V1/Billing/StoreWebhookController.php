<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Stores\GooglePlayClient;
use App\Domain\Billing\Stores\StoreBilling;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Store notifications (Sprint 3D). Each one only triggers a fresh read from
 * the store's API. Apple's are signed (checked); Google's Pub/Sub push must
 * carry the secret token from HQ → Integrations in its URL.
 */
final class StoreWebhookController extends Controller
{
    public function apple(Request $request, StoreBilling $stores): Response
    {
        $payload = (string) $request->input('signedPayload', '');
        try {
            $stores->appleNotification($payload);
        } catch (Throwable $e) {
            report($e);

            return response('', 400);
        }

        return response('', 200);
    }

    public function google(Request $request, StoreBilling $stores, GooglePlayClient $google): Response
    {
        $expected = $google->pushToken();
        if ($expected === '' || ! hash_equals($expected, (string) $request->query('token', ''))) {
            return response('', 403);
        }
        try {
            $stores->googleNotification((string) $request->input('message.messageId', ''), (string) $request->input('message.data', ''));
        } catch (Throwable $e) {
            report($e);

            return response('', 500); // Pub/Sub retries.
        }

        return response('', 204);
    }
}
