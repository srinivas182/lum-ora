<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Billing\EntitlementCatalog;
use App\Domain\Billing\EntitlementService;
use App\Models\LearnerProfile;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a learner route unless the learner's plan includes the feature,
 * e.g. ->middleware('entitled:tests.full'). Limits (weekly lessons, daily
 * Lum AI messages) are counted by the feature itself; this only checks that
 * the feature is included at all.
 */
final class EnsureEntitled
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! isset(EntitlementCatalog::FEATURES[$feature])) {
            throw new InvalidArgumentException("Unknown feature [{$feature}].");
        }

        $learner = $request->route('learner');
        if (is_string($learner)) {
            $learner = LearnerProfile::query()->where('uuid', $learner)->first();
        }

        if (! $learner instanceof LearnerProfile || ! $this->entitlements->allows($learner, $feature)) {
            return response()->json([
                'message' => 'This is part of Premium. A parent can change the plan on the Lumora website.',
                'reason' => 'upgrade_required',
                'feature' => $feature,
            ], 403);
        }

        return $next($request);
    }
}
