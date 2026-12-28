<?php

declare(strict_types=1);

namespace App\Domain\Speech;

use App\Domain\Billing\Stores\Jwt;
use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Voice questions from the app (Sprint 5C, S5-5). The website uses the
 * browser's own recogniser; the app records a short clip (AMR-WB on Android,
 * 16 kHz WAV on iPhone) and it is transcribed here with the speech service set
 * up in HQ → Integrations. The clip is never stored.
 */
final class SpeechToText
{
    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    public function available(): bool
    {
        return IntegrationSetting::query()->whereIn('provider', ['google_speech', 'azure_speech'])->where('enabled', true)->exists();
    }

    /** @param  string  $format  "amr-wb", "wav" or (Sprint 24A, Google only) "webm" */
    public function transcribe(string $audio, string $format, string $language): string
    {
        $locale = SpeechService::LOCALES[$language] ?? 'en-ZA';
        $google = IntegrationSetting::query()->where('provider', 'google_speech')->where('enabled', true)->exists();
        if ($google) {
            return $this->google($audio, $format, $locale);
        }
        if ($format === 'wav' && IntegrationSetting::query()->where('provider', 'azure_speech')->where('enabled', true)->exists()) {
            return $this->azure($audio, $locale);
        }

        throw new RuntimeException('Voice questions need a speech service in HQ → Integrations.');
    }

    private function google(string $audio, string $format, string $locale): string
    {
        $account = json_decode((string) ($this->integrations->credentials('google_speech')['service_account_json'] ?? ''), true);
        if (! is_array($account) || empty($account['client_email']) || empty($account['private_key'])) {
            throw new RuntimeException('Google speech is not set up.');
        }
        $token = Cache::remember('google_tts_token:'.md5((string) $account['client_email']), 3000, function () use ($account): string {
            $uri = (string) ($account['token_uri'] ?? 'https://oauth2.googleapis.com/token');
            $assertion = Jwt::sign([], ['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/cloud-platform', 'aud' => $uri, 'iat' => time(), 'exp' => time() + 3600], (string) $account['private_key'], 'RS256');

            return (string) $this->http->asForm()->timeout(20)->post($uri, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion])->json('access_token');
        });
        $config = match ($format) {
            'amr-wb' => ['encoding' => 'AMR_WB', 'sampleRateHertz' => 16000],
            'webm' => ['encoding' => 'WEBM_OPUS', 'sampleRateHertz' => 48000],
            default => ['encoding' => 'LINEAR16', 'sampleRateHertz' => 16000],
        };
        $response = $this->http->withToken($token)->timeout(30)->post('https://speech.googleapis.com/v1/speech:recognize', [
            'config' => $config + ['languageCode' => $locale, 'alternativeLanguageCodes' => $locale === 'en-ZA' ? [] : ['en-ZA'], 'model' => 'default', 'profanityFilter' => true],
            'audio' => ['content' => base64_encode($audio)],
        ]);
        if ($response->failed()) {
            throw new RuntimeException('Google speech error '.$response->status());
        }

        return trim(collect((array) $response->json('results'))->map(fn ($r): string => (string) data_get($r, 'alternatives.0.transcript', ''))->implode(' '));
    }

    private function azure(string $audio, string $locale): string
    {
        $c = $this->integrations->credentials('azure_speech');
        $response = $this->http->withHeaders(['Ocp-Apim-Subscription-Key' => (string) ($c['key'] ?? ''), 'Accept' => 'application/json'])
            ->withBody($audio, 'audio/wav; codecs=audio/pcm; samplerate=16000')->timeout(30)
            ->post('https://'.($c['region'] ?? '').'.stt.speech.microsoft.com/speech/recognition/conversation/cognitiveservices/v1?language='.$locale.'&profanity=masked');
        if ($response->failed()) {
            throw new RuntimeException('Azure speech error '.$response->status());
        }

        return trim((string) $response->json('DisplayText', ''));
    }
}
