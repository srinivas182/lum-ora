<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Models\MessageLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Delivers one message. Encrypted on the queue because the payload can hold a
 * one-time code. A failed provider call is retried twice with backoff.
 */
final class SendMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 20];

    public function __construct(public readonly int $messageLogId, public readonly OutboundMessage $message)
    {
        $this->onQueue('messages');
    }

    public function handle(MessageRouter $router): void
    {
        $log = MessageLog::query()->find($this->messageLogId);
        if ($log === null) {
            return;
        }

        $result = $router->deliver($log, $this->message);

        if (! $result->ok && $this->attempts() < $this->tries) {
            // Retry with backoff; the log says "failed" until a retry succeeds.
            $this->release($this->backoff[$this->attempts() - 1] ?? 20);
        }
    }
}
