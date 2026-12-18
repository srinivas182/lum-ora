<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Models\LearnerProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a learner-scoped route unless the guardian has given consent for the
 * purpose, e.g. ->middleware('consent:ai_tutor'). Used by Lum AI (Sprint 5),
 * voice (Sprint 6), live sessions (Sprint 17) and School Hub (Sprint 10).
 */
final class EnsureConsent
{
    public function __construct(private readonly ConsentLedger $ledger) {}

    public function handle(Request $request, Closure $next, string $purpose): Response
    {
        $learner = $request->route('learner');
        // Works whether or not route-model binding has run yet.
        if (is_string($learner)) {
            $learner = LearnerProfile::query()->where('uuid', $learner)->first();
        }
        $consentPurpose = ConsentPurpose::from($purpose);

        if (! $learner instanceof LearnerProfile || ! $this->ledger->isGranted($learner, $consentPurpose)) {
            return response()->json([
                'message' => 'A parent or guardian needs to allow this first in the Consent & Privacy Centre.',
                'reason' => 'consent_required',
                'purpose' => $consentPurpose->value,
            ], 403);
        }

        return $next($request);
    }
}
