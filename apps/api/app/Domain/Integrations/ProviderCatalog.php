<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use InvalidArgumentException;

/**
 * Every third-party provider Lumora supports. HQ enables, configures and
 * tests them from HQ → Integrations; nothing is configured in server .env.
 * The live connection test for each provider ships in the sprint that first
 * uses it (liveTestSprint); until then the test checks the settings are complete.
 */
final class ProviderCatalog
{
    /** @var array<string, ProviderDefinition>|null */
    private ?array $providers = null;

    /** @return array<string, ProviderDefinition> */
    public function all(): array
    {
        return $this->providers ??= $this->build();
    }

    public function get(string $key): ProviderDefinition
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Unknown integration provider [{$key}].");
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @return array<string, ProviderDefinition> */
    public function inCategory(IntegrationCategory $category): array
    {
        return array_filter($this->all(), fn (ProviderDefinition $p): bool => $p->category === $category);
    }

    /** @return array<string, ProviderDefinition> */
    private function build(): array
    {
        $s = fn (string $k, string $l, ?string $h = null): ProviderField => ProviderField::secret($k, $l, $h);
        $p = fn (string $k, string $l, bool $r = true, ?string $h = null): ProviderField => ProviderField::plain($k, $l, $r, $h);

        $list = [
            // Payments (South Africa) — live tests in Sprint 9.
            new ProviderDefinition('payfast', 'PayFast', IntegrationCategory::Payments, [$p('merchant_id', 'Merchant ID'), $s('merchant_key', 'Merchant key'), $s('passphrase', 'Passphrase')], 'https://developers.payfast.co.za/docs', ['Create a PayFast merchant account.', 'Set a passphrase under Settings → Developer Settings.', 'Copy the merchant ID, key and passphrase here.'], true, 2),
            new ProviderDefinition('paystack', 'Paystack', IntegrationCategory::Payments, [$p('public_key', 'Public key'), $s('secret_key', 'Secret key')], 'https://paystack.com/docs/api/', ['Open Settings → API Keys & Webhooks in the Paystack dashboard.', 'Copy the test keys first; switch to live keys after testing.'], true, 2),
            new ProviderDefinition('yoco', 'Yoco', IntegrationCategory::Payments, [$p('public_key', 'Public key'), $s('secret_key', 'Secret key'), $s('webhook_secret', 'Webhook secret', 'Filled in by "Test connection", which registers Lumora\'s webhook')], 'https://developer.yoco.com/guides/online-payments', ['In the Yoco portal, open Sales → Payment Gateway.', 'Copy the public and secret keys (test keys first).', 'Press "Test connection": Lumora registers its payment webhook and saves the secret.', 'Families pay once for 1, 3 or 12 months by card; there is no automatic renewal.'], true, 6),
            new ProviderDefinition('ozow', 'Ozow', IntegrationCategory::Payments, [$p('site_code', 'Site code'), $s('private_key', 'Private key'), $s('api_key', 'API key')], 'https://hub.ozow.com/docs', ['Ask Ozow for merchant onboarding.', 'Copy the site code, private key and API key from the merchant admin.', 'Keep the mode on Test until a sandbox payment works; test notices are ignored in Live.', 'Families pay once for 1, 3 or 12 months by instant EFT. Refunds are made in the Ozow portal.'], true, 6),
            new ProviderDefinition('peach', 'Peach Payments', IntegrationCategory::Payments, [$p('entity_id', 'Entity ID (3-D Secure)'), $s('access_token', 'Access token'), $p('recurring_entity_id', 'Recurring entity ID', false, 'If Peach gives a separate entity for card-on-file renewals')], 'https://developer.peachpayments.com/docs/oppwa-guides-card-on-file', ['Request a sandbox account from Peach Payments with card-on-file (recurring) enabled.', 'Copy the entity ID, access token and, if given, the recurring entity ID.', 'Monthly plans: Peach stores the card on the first payment and Lumora charges each renewal.'], true, 6),
            new ProviderDefinition('payu', 'PayU', IntegrationCategory::Payments, [$s('safekey', 'SafeKey'), $p('username', 'SOAP username'), $s('password', 'SOAP password')], 'https://payusahelp.atlassian.net/wiki/spaces/developers/pages/426028/Integration+overview+RPP', ['Ask PayU South Africa for a Redirect Payment Page (RPP) store.', 'Copy the SafeKey and the SOAP API username and password.', 'Families pay once for 1, 3 or 12 months by card or EFT.'], true, 6),

            // SMS — live tests in Sprint 1 (OTP fallback).
            new ProviderDefinition('clickatell', 'Clickatell', IntegrationCategory::Sms, [$s('api_key', 'API key'), $p('sender_id', 'Sender ID', false)], 'https://docs.clickatell.com/', ['Create an SMS integration in the Clickatell portal.', 'Copy its API key.'], true, 1),
            new ProviderDefinition('bulksms', 'BulkSMS', IntegrationCategory::Sms, [$p('token_id', 'Token ID'), $s('token_secret', 'Token secret')], 'https://www.bulksms.com/developer/json/v1/', ['Create an API token under Settings → API Tokens.'], true, 1),
            new ProviderDefinition('smsportal', 'SMSPortal', IntegrationCategory::Sms, [$p('client_id', 'Client ID'), $s('api_secret', 'API secret')], 'https://docs.smsportal.com/', ['Create REST API credentials in SMSPortal.'], true, 1),
            new ProviderDefinition('panacea', 'Panacea Mobile', IntegrationCategory::Sms, [$p('username', 'Username'), $s('password', 'Password'), $p('sender_id', 'Sender ID', false), $p('api_url', 'API URL', false, 'Default https://api.panaceamobile.com/json; your account manager may give another')], 'https://panaceamobile.gitbook.io/panacea-mobile-help-centre/developers/https-api', ['Create a Panacea Mobile account and buy credits.', 'Use the account username and password (or the API password your account manager gives you).'], true, 6),
            new ProviderDefinition('africastalking', "Africa's Talking", IntegrationCategory::Sms, [$p('username', 'App username', true, 'Use "sandbox" for testing'), $s('api_key', 'API key'), $p('sender_id', 'Sender ID or short code', false)], 'https://developers.africastalking.com/docs/sms/sending', ['Create an app in the Africa\'s Talking dashboard.', 'Generate an API key under Settings → API Key.', 'Request an alphanumeric sender ID for South Africa.'], false, 6),
            new ProviderDefinition('vonage', 'Vonage', IntegrationCategory::Sms, [$p('api_key', 'API key'), $s('api_secret', 'API secret'), $p('sender_id', 'Sender ID', false, 'Default Lumora')], 'https://developer.vonage.com/messaging/sms/overview', ['Copy the API key and secret from the Vonage dashboard.', 'Check South African sender ID rules in the Vonage country guide.'], false, 6),
            new ProviderDefinition('twilio', 'Twilio', IntegrationCategory::Sms, [$p('account_sid', 'Account SID'), $s('auth_token', 'Auth token'), $p('from_number', 'From number')], 'https://www.twilio.com/docs/sms', ['Copy the Account SID and Auth token from the Twilio console.'], false, 1),

            // Email — live tests in Sprint 1.
            new ProviderDefinition('brevo', 'Brevo', IntegrationCategory::Email, [$s('api_key', 'API key'), $p('from_address', 'From address'), $p('from_name', 'From name')], 'https://developers.brevo.com/', ['Create an API key under SMTP & API → API Keys.', 'Verify the sending domain.'], false, 1),
            new ProviderDefinition('ses', 'Amazon SES', IntegrationCategory::Email, [$p('key', 'Access key ID'), $s('secret', 'Secret access key'), $p('region', 'Region', true, 'af-south-1 for Cape Town'), $p('from_address', 'From address')], 'https://docs.aws.amazon.com/ses/', ['Verify the sending domain in SES.', 'Create an IAM user with ses:SendEmail only.'], false, 1),
            new ProviderDefinition('mailgun', 'Mailgun', IntegrationCategory::Email, [$p('domain', 'Domain'), $s('secret', 'API key'), $p('endpoint', 'Endpoint', false, 'api.eu.mailgun.net for EU'), $p('from_address', 'From address')], 'https://documentation.mailgun.com/', ['Add and verify the sending domain.', 'Copy the domain API key.'], false, 1),
            new ProviderDefinition('sendgrid', 'SendGrid', IntegrationCategory::Email, [$s('api_key', 'API key'), $p('from_address', 'From address'), $p('from_name', 'From name', false)], 'https://www.twilio.com/docs/sendgrid/api-reference/mail-send/mail-send', ['Authenticate the sending domain in SendGrid.', 'Create an API key with the "Mail Send" permission only.'], false, 6),
            new ProviderDefinition('postmark', 'Postmark', IntegrationCategory::Email, [$s('server_token', 'Server API token'), $p('from_address', 'From address'), $p('from_name', 'From name', false), $p('message_stream', 'Message stream', false, 'Default outbound')], 'https://postmarkapp.com/developer/api/email-api', ['Create a server for Lumora and verify the sending domain.', 'Copy the server API token from the API Tokens tab.'], false, 6),
            new ProviderDefinition('mailjet', 'Mailjet', IntegrationCategory::Email, [$p('api_key', 'API key'), $s('secret_key', 'Secret key'), $p('from_address', 'From address'), $p('from_name', 'From name', false)], 'https://dev.mailjet.com/email/guides/send-api-v31/', ['Validate the sending domain in Mailjet.', 'Copy the API key and secret key from Account settings → REST API keys.'], false, 6),
            new ProviderDefinition('everlytic', 'Everlytic', IntegrationCategory::Email, [$p('username', 'Username'), $s('api_key', 'API key'), $p('from_address', 'From address'), $p('from_name', 'From name', false), $p('test_address', 'Test address', false, 'An HQ inbox for "Test connection"')], 'https://help.everlytic.com/knowledgebase/transactional-email-body-html/', ['Ask Everlytic to enable transactional email on the account.', 'Create an API key under Settings → API.', 'Verify the sending domain.'], true, 6),
            new ProviderDefinition('smtp', 'SMTP server', IntegrationCategory::Email, [$p('host', 'Host'), $p('port', 'Port'), $p('username', 'Username', false), $s('password', 'Password'), $p('encryption', 'Encryption', false, 'tls or ssl'), $p('from_address', 'From address')], 'https://laravel.com/docs/mail', ['Use the SMTP details from your email host.'], false, 1),

            // WhatsApp — live tests in Sprint 1 (WhatsApp OTP sign-in).
            new ProviderDefinition('whatsapp_cloud', 'WhatsApp Cloud API', IntegrationCategory::WhatsApp, [$p('phone_number_id', 'Phone number ID'), $p('business_account_id', 'Business account ID'), $s('access_token', 'Permanent access token'), $s('app_secret', 'App secret (webhooks)'), $s('verify_token', 'Webhook verify token'), $p('otp_template', 'OTP template name', false, 'Approved authentication template; default lumora_otp'), $p('template_language', 'Template language', false, 'Default en')], 'https://developers.facebook.com/docs/whatsapp/cloud-api', ['Create a Meta app with the WhatsApp product.', 'Add and verify the Lumora business number.', 'Create a system user and a permanent token.', 'Submit the OTP message template for approval.'], false, 1),

            // App stores — Sprint 3D (in-app purchase in the apps).
            new ProviderDefinition('app_store', 'App Store (Apple)', IntegrationCategory::Payments, [$p('issuer_id', 'Issuer ID'), $p('key_id', 'Key ID'), $s('private_key', 'In-app purchase key (.p8 contents)'), $p('bundle_id', 'Bundle ID', true, 'za.co.lumora.app'), $p('environment', 'Environment', true, 'sandbox or production')], 'https://developer.apple.com/documentation/appstoreserverapi', ['In App Store Connect → Users and Access → Integrations → In-App Purchase, generate a key and paste the .p8 contents.', 'Create auto-renewable subscriptions for Premium and Platinum and enter their product IDs in HQ → Plans.', 'Set the App Store Server Notifications V2 URL to https://<your domain>/api/v1/webhooks/apple.'], false, 3),
            new ProviderDefinition('google_play', 'Google Play', IntegrationCategory::Payments, [$p('package_name', 'Package name', true, 'za.co.lumora.app'), $s('service_account_json', 'Service account JSON'), $s('rtdn_token', 'Push URL token')], 'https://developer.android.com/google/play/billing/getting-ready', ['Create a service account in Google Cloud, invite it in Play Console with financial and order permissions, and paste its JSON key.', 'Create subscriptions for Premium and Platinum and enter their product IDs in HQ → Plans.', 'Create a Pub/Sub topic for Real-time developer notifications with a push subscription to https://<your domain>/api/v1/webhooks/google?token=<Push URL token>.'], false, 3),

            // AI — live tests in Sprint 4 (Lum AI).
            new ProviderDefinition('openai', 'OpenAI', IntegrationCategory::Ai, [$s('api_key', 'API key'), $p('model', 'Default model', false)], 'https://platform.openai.com/docs', ['Create a project API key with a monthly budget limit.'], false, 5),
            new ProviderDefinition('anthropic', 'Anthropic', IntegrationCategory::Ai, [$s('api_key', 'API key'), $p('model', 'Default model', false)], 'https://docs.claude.com/', ['Create an API key in the Claude Console with a spend limit.'], false, 5),
            new ProviderDefinition('gemini', 'Google Gemini', IntegrationCategory::Ai, [$s('api_key', 'API key'), $p('model', 'Default model', false)], 'https://ai.google.dev/gemini-api/docs', ['Create an API key in Google AI Studio.'], false, 5),

            // Speech — live tests in Sprint 2 (read-aloud for Little Builders).
            // Push (Sprint 6C).
            new ProviderDefinition('expo_push', 'Expo push (apps)', IntegrationCategory::Push, [$p('project_id', 'EAS project ID'), $s('access_token', 'Access token (optional, recommended)')], 'https://docs.expo.dev/push-notifications/sending-notifications/', ['Create the Lumora project in Expo (EAS) and paste its project ID here; the apps read it from Lumora when they start.', 'Under Access tokens, create a robot token and turn on enhanced push security.', 'Upload the Firebase (Android) and APNs (iPhone) credentials in EAS.'], false, 6),
            // Discovery pictures (Sprint 7B, S7-5).
            new ProviderDefinition('openai_images', 'OpenAI images', IntegrationCategory::Images, [$s('api_key', 'API key'), $p('model', 'Model', false, 'gpt-image-1')], 'https://developers.openai.com/api/reference/resources/images', ['Use a separate OpenAI project key with a monthly limit.', 'Lumora asks for small, low-data pictures (quality “low”, WebP).'], false, 7),
            new ProviderDefinition('gemini_images', 'Google Gemini images', IntegrationCategory::Images, [$s('api_key', 'API key'), $p('model', 'Model', false, 'gemini-2.5-flash-image')], 'https://ai.google.dev/gemini-api/docs/image-generation', ['Create an API key in Google AI Studio with billing turned on.', 'Use an image model such as gemini-2.5-flash-image (Imagen has been retired from the Gemini API).'], false, 7),
            new ProviderDefinition('web_push', 'Web push (website)', IntegrationCategory::Push, [$p('public_key', 'VAPID public key'), $s('private_key', 'VAPID private key (PEM)'), $p('subject', 'Contact', true, 'mailto:hq@lumora.co.za')], 'https://datatracker.ietf.org/doc/html/rfc8292', ['Press "Generate keys" in HQ → Notifications, or paste an existing VAPID key pair.', 'Keep the private key secret; changing keys signs every browser out of notifications.'], false, 6),
            new ProviderDefinition('azure_speech', 'Azure Speech', IntegrationCategory::Speech, [$s('key', 'Key'), $p('region', 'Region', true, 'southafricanorth')], 'https://learn.microsoft.com/azure/ai-services/speech-service/', ['Create a Speech resource in South Africa North.', 'Copy key 1 and the region.'], false, 2),
            new ProviderDefinition('google_speech', 'Google Cloud Speech', IntegrationCategory::Speech, [$s('service_account_json', 'Service account JSON')], 'https://cloud.google.com/text-to-speech/docs', ['Enable Text-to-Speech and Speech-to-Text.', 'Create a service account and paste its JSON key.'], false, 2),

            // Sprint 8D: AI presenter videos for careers (S8-4). Stock presenters only, never a look-alike of a real person.
            new ProviderDefinition('heygen', 'HeyGen', IntegrationCategory::Presenter, [$s('api_key', 'API key'), $p('avatar_ids', 'Presenter avatar IDs', true, 'Comma-separated stock avatars; choose a mix of genders and skin tones'), $p('voice_id', 'Voice ID', false, 'Empty = each avatar’s own voice')], 'https://developers.heygen.com/reference/create-video', ['Create an API key in HeyGen → Settings → API.', 'Pick 4–6 stock avatars (a mix of genders and skin tones) and paste their IDs.', 'Set the monthly video cap and cost per video in HQ → Settings.'], false, 8),
            // Video and live — Bunny Stream in Sprint 3, LiveKit (lesson room) in Sprint 17C.
            new ProviderDefinition('bunny_stream', 'Bunny Stream', IntegrationCategory::Video, [$p('library_id', 'Library ID'), $s('api_key', 'Library API key'), $p('cdn_hostname', 'CDN hostname')], 'https://docs.bunny.net/docs/stream', ['Create a Stream library (Johannesburg edge enabled).', 'Copy the library ID, API key and CDN hostname.'], false, 8),
            new ProviderDefinition('livekit', 'LiveKit', IntegrationCategory::Live, [$p('url', 'Server URL'), $p('api_key', 'API key'), $s('api_secret', 'API secret')], 'https://docs.livekit.io/', ['Create a LiveKit Cloud project (choose the region closest to South Africa) or self-host.', 'Create an API key pair and paste the wss:// URL, key and secret.', 'Add the webhook https://<your Lumora domain>/api/v1/webhooks/livekit so recordings are marked ready.', 'Recordings are saved to the storage bucket in HQ → Integrations → Storage; without one, lessons run without recording.'], false, 17),

            // Storage — Sprint 0 environments; live test in Sprint 2 (avatar and media uploads).
            new ProviderDefinition('s3', 'Amazon S3', IntegrationCategory::Storage, [$p('key', 'Access key ID'), $s('secret', 'Secret access key'), $p('region', 'Region', true, 'af-south-1 for Cape Town'), $p('bucket', 'Bucket')], 'https://docs.aws.amazon.com/s3/', ['Create a private bucket in af-south-1.', 'Create an IAM user limited to that bucket.'], false, 2),
            new ProviderDefinition('s3_compatible', 'S3-compatible storage', IntegrationCategory::Storage, [$p('endpoint', 'Endpoint URL'), $p('key', 'Access key'), $s('secret', 'Secret key'), $p('region', 'Region'), $p('bucket', 'Bucket')], 'https://laravel.com/docs/filesystem', ['Use any S3-compatible host (e.g. on the VPS with MinIO).'], false, 2),
        ];

        $byKey = [];
        foreach ($list as $provider) {
            $byKey[$provider->key] = $provider;
        }

        return $byKey;
    }
}
