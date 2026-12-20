<?php

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderCatalog;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\NoProviderConfigured;
use App\Domain\Messaging\OutboundMessage;
use App\Models\MessageLog;
use Illuminate\Support\Facades\Http;

it('follows the Delivery Plan for when each live connection test ships', function () {
    $catalog = app(ProviderCatalog::class);
    $expected = [
        'payfast' => 2, 'paystack' => 2, 'yoco' => 6, 'ozow' => 6, 'peach' => 6, 'payu' => 6,
        'sendgrid' => 6, 'postmark' => 6, 'mailjet' => 6, 'everlytic' => 6, 'panacea' => 6, 'africastalking' => 6, 'vonage' => 6,
        'clickatell' => 1, 'bulksms' => 1, 'smsportal' => 1, 'twilio' => 1,
        'brevo' => 1, 'ses' => 1, 'mailgun' => 1, 'smtp' => 1, 'whatsapp_cloud' => 1,
        'openai' => 5, 'anthropic' => 5, 'gemini' => 5,
        'bunny_stream' => 8, 'livekit' => 17,
    ];
    foreach ($expected as $provider => $sprint) {
        expect($catalog->get($provider)->liveTestSprint)->toBe($sprint, $provider);
    }
});

/**
 * Each provider: credentials, the URL its send call must hit, a fake send
 * response with the provider's message ID, a fake credential-check response.
 */
dataset('senders', [
    'WhatsApp' => ['whatsapp_cloud', IntegrationCategory::WhatsApp, '+27821234567', ['phone_number_id' => '1001', 'business_account_id' => '2', 'access_token' => 't', 'app_secret' => 's', 'verify_token' => 'v'], 'graph.facebook.com/v23.0/1001/messages', ['messages' => [['id' => 'wamid.1']]], 'wamid.1', ['verified_name' => 'Lumora', 'display_phone_number' => '+27 10 000 0000']],
    'Clickatell' => ['clickatell', IntegrationCategory::Sms, '+27821234567', ['api_key' => 'k'], 'platform.clickatell.com/v1/message', ['messages' => [['apiMessageId' => 'c-1', 'accepted' => true]]], 'c-1', ['balance' => 12]],
    'BulkSMS' => ['bulksms', IntegrationCategory::Sms, '+27821234567', ['token_id' => 'a', 'token_secret' => 'b'], 'api.bulksms.com/v1/messages', [['id' => 'b-1']], 'b-1', ['credits' => ['balance' => 5]]],
    'SMSPortal' => ['smsportal', IntegrationCategory::Sms, '+27821234567', ['client_id' => 'a', 'api_secret' => 'b'], 'rest.smsportal.com/bulkmessages', ['eventId' => 77], '77', ['token' => 'jwt']],
    'Twilio' => ['twilio', IntegrationCategory::Sms, '+27821234567', ['account_sid' => 'AC1', 'auth_token' => 't', 'from_number' => '+15550000000'], 'api.twilio.com/2010-04-01/Accounts/AC1/Messages.json', ['sid' => 'SM1'], 'SM1', ['friendly_name' => 'Lumora']],
    'Brevo' => ['brevo', IntegrationCategory::Email, 'p@example.co.za', ['api_key' => 'k', 'from_address' => 'hello@lumora.co.za', 'from_name' => 'Lumora'], 'api.brevo.com/v3/smtp/email', ['messageId' => '<m1>'], '<m1>', ['email' => 'ops@lumora.co.za']],
    'Mailgun' => ['mailgun', IntegrationCategory::Email, 'p@example.co.za', ['domain' => 'mg.lumora.co.za', 'secret' => 'k', 'from_address' => 'hello@lumora.co.za'], 'api.mailgun.net/v3/mg.lumora.co.za/messages', ['id' => '<mg1>'], '<mg1>', ['domain' => ['state' => 'active']]],
    'Postmark' => ['postmark', IntegrationCategory::Email, 'p@example.co.za', ['server_token' => 't', 'from_address' => 'hello@lumora.co.za'], 'api.postmarkapp.com/email', ['MessageID' => 'pm-1', 'ErrorCode' => 0], 'pm-1', ['Name' => 'Lumora']],
    'Mailjet' => ['mailjet', IntegrationCategory::Email, 'p@example.co.za', ['api_key' => 'k', 'secret_key' => 's', 'from_address' => 'hello@lumora.co.za'], 'api.mailjet.com/v3.1/send', ['Messages' => [['Status' => 'success', 'To' => [['MessageID' => 5551]]]]], '5551', ['Data' => []]],
    'Panacea Mobile' => ['panacea', IntegrationCategory::Sms, '+27821234567', ['username' => 'u', 'password' => 'p'], 'api.panaceamobile.com/json?action=message_send', ['status' => 1, 'message' => 'Sent', 'details' => 'pan-1'], 'pan-1', ['status' => 1, 'details' => 120]],
    "Africa's Talking" => ['africastalking', IntegrationCategory::Sms, '+27821234567', ['username' => 'lumora', 'api_key' => 'k'], 'api.africastalking.com/version1/messaging', ['SMSMessageData' => ['Recipients' => [['status' => 'Success', 'messageId' => 'ATX1']]]], 'ATX1', ['UserData' => ['balance' => 'ZAR 100']]],
    'Vonage' => ['vonage', IntegrationCategory::Sms, '+27821234567', ['api_key' => 'k', 'api_secret' => 's'], 'rest.nexmo.com/sms/json', ['messages' => [['status' => '0', 'message-id' => 'vg-1']]], 'vg-1', ['value' => 12.5]],
    'Amazon SES' => ['ses', IntegrationCategory::Email, 'p@example.co.za', ['key' => 'AKID', 'secret' => 's', 'region' => 'af-south-1', 'from_address' => 'hello@lumora.co.za'], 'email.af-south-1.amazonaws.com/v2/email/outbound-emails', ['MessageId' => 'ses-1'], 'ses-1', ['ProductionAccessEnabled' => true]],
]);

it('sends through each provider and records the provider message ID', function (string $provider, IntegrationCategory $channel, string $to, array $credentials, string $sendUrl, array $sendResponse, string $messageId) {
    app(IntegrationManager::class)->save($provider, $credentials, true);
    Http::fake([
        'rest.smsportal.com/Authentication' => Http::response(['token' => 'jwt']),
        '*' => Http::response($sendResponse, 200),
    ]);

    $log = app(MessageRouter::class)->send(new OutboundMessage($channel, $to, 'Hello from Lumora', 'test', 'Test'));

    expect($log->refresh()->status->value)->toBe('sent')->and($log->provider_message_id)->toBe($messageId);
    Http::assertSent(fn ($request) => str_contains($request->url(), $sendUrl));
})->with('senders');

it('checks credentials without sending anything (Test connection)', function (string $provider, IntegrationCategory $channel, string $to, array $credentials, string $sendUrl, array $sendResponse, string $messageId, array $checkResponse) {
    $manager = app(IntegrationManager::class);
    $manager->save($provider, $credentials, true);
    Http::fake(['*' => Http::response($checkResponse, 200)]);

    $result = $manager->test($provider);

    expect($result->ok)->toBeTrue($result->message)->and($result->message)->toStartWith('Connected');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), $sendUrl));
})->with('senders');

it('reports a provider that rejects the credentials', function () {
    $manager = app(IntegrationManager::class);
    $manager->save('bulksms', ['token_id' => 'a', 'token_secret' => 'wrong'], true);
    Http::fake(['*' => Http::response(['detail' => 'Unauthorized'], 401)]);

    $result = $manager->test('bulksms');
    expect($result->ok)->toBeFalse()->and($result->message)->toContain('HTTP 401');
});

it('marks a message failed with a safe error when the provider refuses it', function () {
    app(IntegrationManager::class)->save('brevo', ['api_key' => 'k', 'from_address' => 'a@b.co', 'from_name' => 'L'], true);
    Http::fake(['*' => Http::response(['message' => 'Sender not verified'], 400)]);

    $log = app(MessageRouter::class)->send(new OutboundMessage(IntegrationCategory::Email, 'p@example.co.za', 'Body with secret 123456'));

    expect($log->refresh()->status->value)->toBe('failed')
        ->and($log->error)->toBe('HTTP 400: Sender not verified')
        ->and(MessageLog::first()->destination_masked)->toBe('p•••@example.co.za');
});

it('refuses to send when no provider is enabled for the channel', function () {
    app(MessageRouter::class)->send(new OutboundMessage(IntegrationCategory::Sms, '+27821234567', 'Hi'));
})->throws(NoProviderConfigured::class);
