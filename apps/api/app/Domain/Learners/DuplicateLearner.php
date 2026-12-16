<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The parent already has a child with this name and date of birth. They can confirm and continue. */
final class DuplicateLearner extends RuntimeException
{
    public function __construct(public readonly string $firstName)
    {
        parent::__construct("You already added {$firstName} with this date of birth. Add another child with the same details?");
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => 'possible_duplicate'], 409);
    }
}
