<?php

declare(strict_types=1);

namespace App\Domain\Speech;

use App\Domain\Billing\Stores\Jwt;
use App\Domain\Integrations\IntegrationManager;
use App\Models\ContentItem;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Read-aloud voices (Sprint 4D, S4-4). The device's voice is the default.
 * When HQ picks Azure or Google for a language, each piece of published text
 * is turned into a small MP3 once, cached by its text and voice, and served
 * through a short-lived signed link. Only text from published content is
 * ever spoken, never text a client sends.
 */
final class SpeechService
{
    /** South African voices where the services have them (HQ can choose others). */
    public const AZURE_DEFAULTS = ['en' => 'en-ZA-LeahNeural', 'af' => 'af-ZA-AdriNeural', 'zu' => 'zu-ZA-ThandoNeural'];

    public const LOCALES = ['en' => 'en-ZA', 'af' => 'af-ZA', 'zu' => 'zu-ZA', 'xh' => 'xh-ZA', 'st' => 'st-ZA', 'tn' => 'tn-ZA', 'nso' => 'nso-ZA', 'ts' => 'ts-ZA', 'ss' => 'ss-ZA', 've' => 've-ZA', 'nr' => 'nr-ZA'];

    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    /** @return object{source: string, voice: string|null} */
    public function voiceFor(string $language): object
    {
        $row = DB::table('speech_voices')->where('language', $language)->first();

        return (object) ['source' => (string) ($row->source ?? 'device'), 'voice' => $row->voice ?? null];
    }

    /**
     * The text of one part of a published item: "read_aloud", "stem", "paragraph:N" or "step:N".
     */
    public function textOf(ContentItem $item, string $part): ?string
    {
        $body = $item->publishedVersion?->body;
        if (! is_array($body)) {
            return null;
        }
        if (preg_match('/^(paragraph|step):(\d{1,2})$/', $part, $m) === 1) {
            $list = $m[1] === 'paragraph' ? (array) ($body['paragraphs'] ?? []) : (array) ($body['steps'] ?? []);
            $entry = $list[(int) $m[2]] ?? null;

            return is_string($entry) ? $entry : (is_array($entry) ? (string) ($entry['read_aloud'] ?? $entry['text'] ?? '') : null);
        }

        return match ($part) {
            'read_aloud' => (string) ($body['read_aloud'] ?? $body['stem'] ?? ''),
            'stem' => (string) ($body['stem'] ?? ''),
            'problem' => (string) ($body['problem'] ?? ''),
            default => null,
        };
    }

    /**
     * A signed link to the clip, generating it once; null means "use the device voice".
     */
    public function clipUrl(string $text, string $language): ?string
    {
        $voice = $this->voiceFor($language);
        if ($voice->source === 'device' || trim($text) === '') {
            return null;
        }
        $hash = sha1($voice->source.'|'.($voice->voice ?? '').'|'.$language.'|'.$text);
        $path = "speech/{$hash}.mp3";
        if (! Storage::disk('local')->exists($path)) {
            try {
                $audio = $voice->source === 'azure' ? $this->azure($text, $language, $voice->voice) : $this->google($text, $language, $voice->voice);
            } catch (\Throwable $e) {
                report($e);

                return null; // The device voice takes over.
            }
            Storage::disk('local')->put($path, $audio);
        }

        return URL::temporarySignedRoute('api.v1.speech.clip', now()->addMinutes(30), ['hash' => $hash]);
    }

    private function azure(string $text, string $language, ?string $voice): string
    {
        $c = $this->integrations->credentials('azure_speech');
        $region = (string) ($c['region'] ?? '');
        $name = $voice ?? self::AZURE_DEFAULTS[$language] ?? 'en-ZA-LeahNeural';
        $locale = self::LOCALES[$language] ?? 'en-ZA';
        $ssml = '<speak version="1.0" xml:lang="'.$locale.'"><voice name="'.htmlspecialchars($name, ENT_XML1).'"><prosody rate="-8%">'.htmlspecialchars($text, ENT_XML1).'</prosody></voice></speak>';
        $response = $this->http->withHeaders([
            'Ocp-Apim-Subscription-Key' => (string) ($c['key'] ?? ''),
            'Content-Type' => 'application/ssml+xml',
            'X-Microsoft-OutputFormat' => 'audio-16khz-32kbitrate-mono-mp3',
            'User-Agent' => 'Lumora',
        ])->timeout(20)->withBody($ssml, 'application/ssml+xml')->post("https://{$region}.tts.speech.microsoft.com/cognitiveservices/v1");
        if ($response->failed()) {
            throw new RuntimeException('Azure speech error '.$response->status());
        }

        return $response->body();
    }

    private function google(string $text, string $language, ?string $voice): string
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
        $response = $this->http->withToken($token)->timeout(20)->post('https://texttospeech.googleapis.com/v1/text:synthesize', [
            'input' => ['text' => $text],
            'voice' => array_filter(['languageCode' => self::LOCALES[$language] ?? 'en-ZA', 'name' => $voice]),
            'audioConfig' => ['audioEncoding' => 'MP3', 'speakingRate' => 0.92],
        ]);
        if ($response->failed() || ! is_string($response->json('audioContent'))) {
            throw new RuntimeException('Google speech error '.$response->status());
        }

        return (string) base64_decode((string) $response->json('audioContent'), true);
    }
}
