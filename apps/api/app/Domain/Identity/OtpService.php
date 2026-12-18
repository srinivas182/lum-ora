<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\MessageStatus;
use App\Domain\Messaging\OutboundMessage;
use App\Jobs\OtpSmsFallback;
use App\Models\MessageLog;
use App\Models\OtpChallenge;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Issues and checks one-time codes sent by WhatsApp, SMS or email.
 *
 * - Codes are 6 digits, valid for 10 minutes, with 5 attempts per code.
 * - Phones get WhatsApp first; if it is not delivered within 30 seconds a new
 *   code goes by SMS (South African numbers only).
 * - Resend cooldown grows 30 s → 60 s → 120 s. At most 5 codes per destination
 *   and 10 per IP address in an hour.
 * - A "silent" challenge looks identical to the caller but sends nothing; it is
 *   used for sign-in to unknown accounts so numbers cannot be enumerated.
 * - Codes and verification tokens are stored only as keyed hashes.
 */
final class OtpService
{
    public const CODE_TTL_MINUTES = 10;

    public const VERIFICATION_TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const FALLBACK_AFTER_SECONDS = 30;

    /** @var list<int> */
    public const COOLDOWNS = [30, 60, 120];

    public const PER_DESTINATION_PER_HOUR = 5;

    public const PER_IP_PER_HOUR = 10;

    public function __construct(private readonly MessageRouter $router) {}

    /** Lower-case email or E.164 phone, or null if the input is neither. */
    public static function normaliseDestination(string $input): ?string
    {
        $input = trim($input);
        if (str_contains($input, '@')) {
            $email = mb_strtolower($input);

            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
        }

        return PhoneNumber::normalise($input);
    }

    /** @throws OtpException */
    public function issue(string $destination, OtpPurpose $purpose, ?string $ip, bool $silent = false, ?OtpChannel $channel = null): OtpChallenge
    {
        $this->throttle($destination, $ip);

        $challenge = new OtpChallenge([
            'destination_hash' => self::hashDestination($destination),
            'destination' => $destination,
            'destination_masked' => PhoneNumber::maskAny($destination),
            'purpose' => $purpose,
            'channel' => $this->pickChannel($destination, $channel, $silent),
            'max_attempts' => self::MAX_ATTEMPTS,
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            'ip_address' => $ip,
        ]);
        $challenge->save();

        $this->dispatchCode($challenge, $silent);

        return $challenge;
    }

    /** @throws OtpException */
    public function resend(OtpChallenge $challenge, ?OtpChannel $channel, ?string $ip): OtpChallenge
    {
        if ($challenge->consumed_at !== null) {
            throw OtpException::expired();
        }

        $wait = $this->secondsUntilResend($challenge);
        if ($wait > 0) {
            throw OtpException::cooldown($wait);
        }

        $destination = $challenge->destination;
        $this->throttle($destination, $ip);

        $silent = $challenge->code_hash === null && $challenge->send_count > 0;
        $challenge->forceFill([
            'channel' => $this->pickChannel($destination, $channel ?? ($challenge->channel === OtpChannel::Email ? null : $challenge->channel), $silent),
            'attempts' => 0,
            'locked_at' => null,
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        $this->dispatchCode($challenge, $silent);

        return $challenge;
    }

    /**
     * Checks a code. Returns a short-lived verification token on success.
     *
     * @throws OtpException
     */
    public function verify(string $challengeId, string $code): string
    {
        $challenge = Str::isUuid($challengeId) ? OtpChallenge::query()->find($challengeId) : null;
        if ($challenge === null) {
            throw OtpException::wrongCode(0);
        }
        if ($challenge->locked_at !== null) {
            throw OtpException::locked();
        }
        if ($challenge->consumed_at !== null || $challenge->isExpired()) {
            throw OtpException::expired();
        }

        $code = preg_replace('/\D/', '', $code) ?? '';
        $matches = $challenge->code_hash !== null && hash_equals($challenge->code_hash, self::hashCode($challenge->id, $code));

        if (! $matches) {
            $challenge->attempts++;
            $left = max(0, $challenge->max_attempts - $challenge->attempts);
            if ($left === 0) {
                $challenge->locked_at = now();
            }
            $challenge->save();

            throw $left === 0 ? OtpException::locked() : OtpException::wrongCode($left);
        }

        $token = Str::random(48);
        $challenge->forceFill([
            'consumed_at' => now(),
            'verification_token_hash' => self::hashToken($token),
            'verification_expires_at' => now()->addMinutes(self::VERIFICATION_TTL_MINUTES),
        ])->save();

        return $token;
    }

    /**
     * Exchanges a verification token (once) for the destination it proves.
     *
     * @throws OtpException
     */
    public function redeem(string $token, OtpPurpose ...$purposes): VerifiedDestination
    {
        $challenge = OtpChallenge::query()->where('verification_token_hash', self::hashToken($token))->first();

        if ($challenge === null
            || ! in_array($challenge->purpose, $purposes, true)
            || $challenge->verification_used_at !== null
            || $challenge->verification_expires_at === null
            || $challenge->verification_expires_at->isPast()) {
            throw OtpException::invalidToken();
        }

        $challenge->forceFill(['verification_used_at' => now()])->save();

        return new VerifiedDestination($challenge->destination, $challenge->purpose);
    }

    /**
     * Sends a fresh code by SMS when WhatsApp has not been delivered. Returns
     * true if an SMS was sent. Called by the delayed OtpSmsFallback job.
     */
    public function fallbackToSms(OtpChallenge $challenge): bool
    {
        if ($challenge->channel !== OtpChannel::WhatsApp
            || $challenge->code_hash === null
            || $challenge->consumed_at !== null
            || $challenge->locked_at !== null
            || $challenge->isExpired()
            || ! PhoneNumber::isSouthAfrican($challenge->destination)
            || ! $this->router->available(IntegrationCategory::Sms)) {
            return false;
        }

        $whatsapp = $challenge->last_message_log_id !== null ? MessageLog::query()->find($challenge->last_message_log_id) : null;
        if ($whatsapp !== null && $whatsapp->status->reached()) {
            return false;
        }

        $challenge->channel = OtpChannel::Sms;
        $this->sendFreshCode($challenge, $whatsapp);

        return true;
    }

    public function secondsUntilResend(OtpChallenge $challenge): int
    {
        if ($challenge->last_sent_at === null) {
            return 0;
        }

        $cooldown = self::COOLDOWNS[min(max($challenge->send_count - 1, 0), count(self::COOLDOWNS) - 1)];
        $elapsed = (int) $challenge->last_sent_at->diffInSeconds(now(), true);

        return max(0, $cooldown - $elapsed);
    }

    public static function hashDestination(string $destination): string
    {
        return hash_hmac('sha256', 'dest|'.mb_strtolower($destination), self::key());
    }

    private static function hashCode(string $challengeId, string $code): string
    {
        return hash_hmac('sha256', "code|{$challengeId}|{$code}", self::key());
    }

    private static function hashToken(string $token): string
    {
        return hash_hmac('sha256', 'verify|'.$token, self::key());
    }

    private static function key(): string
    {
        return (string) config('app.key');
    }

    private function dispatchCode(OtpChallenge $challenge, bool $silent): void
    {
        if ($silent) {
            $challenge->forceFill(['code_hash' => null, 'send_count' => $challenge->send_count + 1, 'last_sent_at' => now()])->save();

            return;
        }

        $this->sendFreshCode($challenge, null);

        if ($challenge->channel === OtpChannel::WhatsApp && PhoneNumber::isSouthAfrican($challenge->destination)) {
            OtpSmsFallback::dispatch($challenge->id)->delay(now()->addSeconds(self::FALLBACK_AFTER_SECONDS));
        }
    }

    private function sendFreshCode(OtpChallenge $challenge, ?MessageLog $fallbackOf): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $challenge->forceFill([
            'code_hash' => self::hashCode($challenge->id, $code),
            'send_count' => $challenge->send_count + 1,
            'last_sent_at' => now(),
        ])->save();

        $log = $this->router->send(new OutboundMessage(
            channel: $challenge->channel->category(),
            to: $challenge->destination,
            text: $challenge->purpose->messageText($code),
            purpose: 'otp_'.$challenge->purpose->value,
            subject: $challenge->purpose->emailSubject(),
            otpCode: $code,
        ), fallbackOf: $fallbackOf);

        $challenge->forceFill(['last_message_log_id' => $log->id])->save();

        if ($log->refresh()->status === MessageStatus::Failed && $challenge->channel === OtpChannel::WhatsApp
            && PhoneNumber::isSouthAfrican($challenge->destination) && $this->router->available(IntegrationCategory::Sms)) {
            // WhatsApp refused straight away (e.g. template not approved yet): go to SMS now.
            $challenge->channel = OtpChannel::Sms;
            $this->sendFreshCode($challenge, $log);
        }
    }

    /** @throws OtpException */
    private function pickChannel(string $destination, ?OtpChannel $requested, bool $silent): OtpChannel
    {
        if (str_contains($destination, '@')) {
            if ($silent || $this->router->available(IntegrationCategory::Email)) {
                return OtpChannel::Email;
            }
            throw OtpException::noChannel();
        }

        $smsAllowed = PhoneNumber::isSouthAfrican($destination);
        $whatsapp = $silent || $this->router->available(IntegrationCategory::WhatsApp);
        $sms = $smsAllowed && ($silent || $this->router->available(IntegrationCategory::Sms));

        if ($requested === OtpChannel::Sms && $sms) {
            return OtpChannel::Sms;
        }
        if ($whatsapp) {
            return OtpChannel::WhatsApp;
        }
        if ($sms) {
            return OtpChannel::Sms;
        }

        throw OtpException::noChannel();
    }

    /** @throws OtpException */
    private function throttle(string $destination, ?string $ip): void
    {
        $keys = [
            ['otp:dest:'.self::hashDestination($destination), self::PER_DESTINATION_PER_HOUR],
            ['otp:ip:'.($ip ?? 'none'), self::PER_IP_PER_HOUR],
        ];

        foreach ($keys as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw OtpException::tooMany(RateLimiter::availableIn($key));
            }
        }
        foreach ($keys as [$key]) {
            RateLimiter::hit($key, 3600);
        }
    }
}
