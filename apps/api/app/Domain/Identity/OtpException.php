<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A one-time-code request or check that cannot go ahead. Rendered as JSON
 * with a stable "reason" the apps can show in the right language.
 */
final class OtpException extends RuntimeException
{
    /** @param  array<string, int|string|null>  $context */
    private function __construct(string $message, public readonly string $reason, public readonly int $status, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    public static function tooMany(int $retryAfter): self
    {
        return new self('Too many codes requested. Please wait and try again.', 'too_many_requests', 429, ['retry_after' => $retryAfter]);
    }

    public static function cooldown(int $retryAfter): self
    {
        return new self('Please wait before asking for another code.', 'cooldown', 429, ['retry_after' => $retryAfter]);
    }

    public static function wrongCode(int $attemptsLeft): self
    {
        return new self('That code is not right.', 'invalid_code', 422, ['attempts_left' => $attemptsLeft]);
    }

    public static function locked(): self
    {
        return new self('Too many wrong codes. Ask for a new code.', 'locked', 423);
    }

    public static function expired(): self
    {
        return new self('This code has expired. Ask for a new code.', 'expired', 410);
    }

    public static function noChannel(): self
    {
        return new self('We cannot send codes to this destination right now. Try email instead or contact support.', 'no_channel', 503);
    }

    public static function invalidToken(): self
    {
        return new self('Your verification has expired. Please verify again.', 'invalid_verification', 422);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => $this->reason, ...$this->context], $this->status);
    }
}
