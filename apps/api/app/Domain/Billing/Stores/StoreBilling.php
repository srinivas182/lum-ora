<?php

declare(strict_types=1);

namespace App\Domain\Billing\Stores;

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Apple and Google subscriptions bought in the apps (Sprint 3D, S3-5).
 *
 * 1. Behind the parent PIN, the app asks for a purchase intent for a child
 *    and plan. Its token goes to the store as Apple's appAccountToken /
 *    Google's obfuscatedAccountId, tying the purchase to that child.
 * 2. After the store purchase, the app sends the transaction (Apple) or
 *    purchase token (Google). The server reads it from the store's own API,
 *    checks the app, product and token, and grants the plan.
 * 3. Store notifications only trigger a fresh read from the store's API, so a
 *    forged notification can change nothing.
 *
 * The stores are the merchant of record: they bill, refund and send receipts.
 */
final class StoreBilling
{
    public function __construct(
        private readonly AppStoreClient $apple,
        private readonly GooglePlayClient $google,
        private readonly EntitlementService $entitlements,
    ) {}

    /** @return array{token: string, product_id: string} */
    public function intent(LearnerProfile $learner, Plan $plan, User $payer, string $store): array
    {
        $product = $store === 'apple' ? $plan->apple_product_id : $plan->google_product_id;
        if ($plan->is_free || ! $plan->active || empty($product)) {
            throw ValidationException::withMessages(['plan' => 'This plan can’t be bought in the app yet.']);
        }
        $current = $this->entitlements->current($learner);
        if ($current !== null && in_array($current->source, [SubscriptionSource::Web, SubscriptionSource::HqGrant], true)) {
            throw ValidationException::withMessages(['plan' => 'This plan is managed on the website.']);
        }
        $other = $store === 'apple' ? SubscriptionSource::Google : SubscriptionSource::Apple;
        if ($current !== null && $current->source === $other) {
            throw ValidationException::withMessages(['plan' => 'This plan was bought on another kind of phone. Change it there.']);
        }

        $token = (string) Str::uuid();
        DB::table('store_intents')->insert([
            'token' => $token, 'store' => $store, 'learner_profile_id' => $learner->id, 'plan_id' => $plan->id,
            'payer_user_id' => $payer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['token' => $token, 'product_id' => (string) $product];
    }

    /** Verifies an App Store purchase from the app and grants the plan. */
    public function verifyApple(string $transactionId, User $payer): Subscription
    {
        $tx = $this->apple->transaction($transactionId);
        if (($tx['bundleId'] ?? null) !== $this->apple->bundleId()) {
            throw ValidationException::withMessages(['transaction' => 'This purchase is not for Lumora.']);
        }
        $intent = $this->intentFor('apple', (string) ($tx['appAccountToken'] ?? ''), $payer);
        $plan = Plan::query()->where('apple_product_id', (string) ($tx['productId'] ?? ''))->first();
        if ($plan === null || $plan->id !== (int) $intent->plan_id) {
            throw ValidationException::withMessages(['transaction' => 'This purchase does not match the plan chosen.']);
        }
        $original = (string) ($tx['originalTransactionId'] ?? $transactionId);
        $state = $this->apple->subscription($original);

        return $this->applyApple($original, $state ?? ['status' => 1, 'transaction' => $tx, 'renewal' => []], (int) $intent->learner_profile_id, $payer->id);
    }

    /** Verifies a Google Play purchase from the app, acknowledges it and grants the plan. */
    public function verifyGoogle(string $purchaseToken, User $payer): Subscription
    {
        $sub = $this->google->subscription($purchaseToken);
        $intent = $this->intentFor('google', (string) ($sub['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? ''), $payer);
        $productId = (string) ($sub['lineItems'][0]['productId'] ?? '');
        $plan = Plan::query()->where('google_product_id', $productId)->first();
        if ($plan === null || $plan->id !== (int) $intent->plan_id) {
            throw ValidationException::withMessages(['purchase' => 'This purchase does not match the plan chosen.']);
        }
        if (($sub['acknowledgementState'] ?? null) === 'ACKNOWLEDGEMENT_STATE_PENDING') {
            $this->google->acknowledge($productId, $purchaseToken);
        }

        return $this->applyGoogle($purchaseToken, $sub, (int) $intent->learner_profile_id, $payer->id);
    }

    /** App Store Server Notification V2: re-read the subscription from Apple. */
    public function appleNotification(string $signedPayload): void
    {
        $notification = Jwt::decodeAppleJws($signedPayload);
        $key = (string) ($notification['notificationUUID'] ?? '');
        $type = (string) ($notification['notificationType'] ?? 'unknown');
        if ($key === '' || ! $this->firstTime('apple', $key, $type, $notification)) {
            return;
        }
        $signedTx = (string) ($notification['data']['signedTransactionInfo'] ?? '');
        if ($signedTx === '') {
            return; // TEST notifications and others without a transaction.
        }
        $original = (string) (Jwt::decodeAppleJws($signedTx)['originalTransactionId'] ?? '');
        $existing = Subscription::query()->where('gateway', 'apple')->where('gateway_reference', $original)->first();
        if ($existing === null) {
            return; // Not verified from the app yet; the app's verify call creates it.
        }
        $state = $this->apple->subscription($original);
        if ($state !== null) {
            $this->applyApple($original, $state, $existing->learner_profile_id, $existing->payer_user_id);
        }
    }

    /** Google real-time developer notification (Pub/Sub push): re-read from Google. */
    public function googleNotification(string $messageId, string $data): void
    {
        $payload = json_decode((string) base64_decode($data, true), true);
        $token = is_array($payload) ? (string) ($payload['subscriptionNotification']['purchaseToken'] ?? '') : '';
        if ($token === '' || ($payload['packageName'] ?? null) !== $this->google->packageName() || ! $this->firstTime('google', $messageId, (string) ($payload['subscriptionNotification']['notificationType'] ?? 'unknown'), $payload)) {
            return;
        }
        $sub = $this->google->subscription($token);
        $existing = Subscription::query()->where('gateway', 'google')->where('gateway_reference', $token)->first()
            ?? (isset($sub['linkedPurchaseToken']) ? Subscription::query()->where('gateway', 'google')->where('gateway_reference', (string) $sub['linkedPurchaseToken'])->first() : null);
        if ($existing !== null) {
            $this->applyGoogle($token, $sub, $existing->learner_profile_id, $existing->payer_user_id);
        }
    }

    /**
     * @param  array{status: int, transaction: array<string, mixed>, renewal: array<string, mixed>}  $state
     */
    private function applyApple(string $original, array $state, int $learnerId, ?int $payerId): Subscription
    {
        $tx = $state['transaction'];
        $plan = Plan::query()->where('apple_product_id', (string) ($tx['productId'] ?? ''))->firstOrFail();
        $end = isset($tx['expiresDate']) ? Carbon::createFromTimestampMs((int) $tx['expiresDate']) : null;
        $grace = isset($state['renewal']['gracePeriodExpiresDate']) ? Carbon::createFromTimestampMs((int) $state['renewal']['gracePeriodExpiresDate']) : null;
        $renews = (int) ($state['renewal']['autoRenewStatus'] ?? 1) === 1;

        [$status, $graceUntil] = match ($state['status']) {
            1 => [$renews ? SubscriptionStatus::Active : SubscriptionStatus::Cancelled, null],
            3, 4 => [SubscriptionStatus::PastDue, $grace],
            default => [SubscriptionStatus::Expired, null], // 2 expired, 5 revoked
        };
        if (isset($tx['revocationDate'])) {
            [$status, $graceUntil] = [SubscriptionStatus::Expired, null];
        }

        return $this->save('apple', $original, $learnerId, $payerId, $plan, $status, $end, $graceUntil, ! $renews, isset($tx['purchaseDate']) ? Carbon::createFromTimestampMs((int) $tx['purchaseDate']) : null, (int) ($tx['price'] ?? 0), (string) ($tx['currency'] ?? ''));
    }

    /** @param  array<string, mixed>  $sub */
    private function applyGoogle(string $token, array $sub, int $learnerId, ?int $payerId): Subscription
    {
        $line = (array) ($sub['lineItems'][0] ?? []);
        $plan = Plan::query()->where('google_product_id', (string) ($line['productId'] ?? ''))->firstOrFail();
        $end = isset($line['expiryTime']) ? Carbon::parse((string) $line['expiryTime']) : null;
        $renews = (bool) ($line['autoRenewingPlan']['autoRenewEnabled'] ?? false);

        [$status, $graceUntil] = match ((string) ($sub['subscriptionState'] ?? '')) {
            'SUBSCRIPTION_STATE_ACTIVE' => [$renews ? SubscriptionStatus::Active : SubscriptionStatus::Cancelled, null],
            'SUBSCRIPTION_STATE_IN_GRACE_PERIOD' => [SubscriptionStatus::PastDue, $end],
            'SUBSCRIPTION_STATE_ON_HOLD', 'SUBSCRIPTION_STATE_PAUSED' => [SubscriptionStatus::PastDue, null],
            'SUBSCRIPTION_STATE_CANCELED' => [SubscriptionStatus::Cancelled, null],
            'SUBSCRIPTION_STATE_PENDING' => [SubscriptionStatus::Pending, null],
            default => [SubscriptionStatus::Expired, null],
        };

        // An upgrade or downgrade in Google Play replaces the old purchase token.
        if (isset($sub['linkedPurchaseToken'])) {
            Subscription::query()->where('gateway', 'google')->where('gateway_reference', (string) $sub['linkedPurchaseToken'])
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value, SubscriptionStatus::Cancelled->value])
                ->update(['status' => SubscriptionStatus::Expired->value, 'cancelled_at' => now()]);
        }

        return $this->save('google', $token, $learnerId, $payerId, $plan, $status, $end, $graceUntil, ! $renews, isset($sub['startTime']) ? Carbon::parse((string) $sub['startTime']) : null, 0, '');
    }

    private function save(string $store, string $reference, int $learnerId, ?int $payerId, Plan $plan, SubscriptionStatus $status, ?Carbon $end, ?Carbon $grace, bool $cancelAtEnd, ?Carbon $start, int $priceMilli, string $currency): Subscription
    {
        return DB::transaction(function () use ($store, $reference, $learnerId, $payerId, $plan, $status, $end, $grace, $cancelAtEnd, $start, $priceMilli, $currency): Subscription {
            $sub = Subscription::query()->firstOrNew(['gateway' => $store, 'gateway_reference' => $reference]);
            $sub->fill([
                'learner_profile_id' => $sub->exists ? $sub->learner_profile_id : $learnerId,
                'payer_user_id' => $sub->exists ? $sub->payer_user_id : $payerId,
                'plan_id' => $plan->id,
                'source' => $store === 'apple' ? SubscriptionSource::Apple : SubscriptionSource::Google,
                'status' => $status,
                'price_cents' => $currency === 'ZAR' ? intdiv($priceMilli, 10) : 0,
                'current_period_start' => $start ?? $sub->current_period_start ?? now(),
                'current_period_end' => $end,
                'grace_until' => $grace,
                'cancel_at_period_end' => $cancelAtEnd,
                'cancelled_at' => in_array($status, [SubscriptionStatus::Cancelled, SubscriptionStatus::Expired], true) ? ($sub->cancelled_at ?? now()) : null,
            ])->save();

            // A store plan replaces any older store plan for the same child.
            Subscription::query()->where('learner_profile_id', $sub->learner_profile_id)->whereKeyNot($sub->id)
                ->where('source', $sub->source->value)->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
                ->update(['status' => SubscriptionStatus::Expired->value, 'cancelled_at' => now()]);

            activity('billing')->performedOn($sub)->withProperties(['store' => $store, 'status' => $status->value, 'plan' => $plan->key])->event('store_subscription')->log('Store subscription updated');

            return $sub->refresh();
        });
    }

    private function intentFor(string $store, string $token, User $payer): object
    {
        $intent = Str::isUuid($token) ? DB::table('store_intents')->where('token', $token)->where('store', $store)->first() : null;
        if ($intent === null || (int) $intent->payer_user_id !== $payer->id) {
            throw ValidationException::withMessages(['purchase' => 'We couldn’t match this purchase to your family. Try “Restore purchases”.']);
        }
        DB::table('store_intents')->where('token', $token)->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);

        return $intent;
    }

    /** @param  array<string, mixed>  $payload */
    private function firstTime(string $gateway, string $key, string $type, array $payload): bool
    {
        return DB::table('billing_events')->insertOrIgnore([
            'gateway' => $gateway, 'event_key' => mb_substr($key, 0, 191), 'type' => mb_substr($type, 0, 64),
            'payload' => json_encode($payload), 'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }
}
