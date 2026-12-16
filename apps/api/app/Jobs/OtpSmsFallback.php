<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Identity\OtpService;
use App\Models\OtpChallenge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs 30 seconds after a WhatsApp code is sent. If WhatsApp has not reported
 * the message as delivered, a fresh code goes by SMS.
 */
final class OtpSmsFallback implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $challengeId)
    {
        $this->onQueue('messages');
    }

    public function handle(OtpService $otp): void
    {
        $challenge = OtpChallenge::query()->find($this->challengeId);
        if ($challenge === null || $challenge->last_sent_at === null) {
            return;
        }

        // On a queue without delays (e.g. "sync" in development) do nothing early.
        $elapsed = (int) $challenge->last_sent_at->diffInSeconds(now(), true);
        if ($elapsed < OtpService::FALLBACK_AFTER_SECONDS - 5) {
            return;
        }

        $otp->fallbackToSms($challenge);
    }
}
