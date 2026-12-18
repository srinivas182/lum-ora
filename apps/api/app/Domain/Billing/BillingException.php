<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A billing action that cannot go ahead, with a message for the parent. */
final class BillingException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'billing_error', public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => $this->reason], $this->status);
    }
}
