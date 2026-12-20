<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Consent\ConsentPurpose;
use App\Domain\Schools\SchoolHub;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Linking a learner to a school class (Sprint 10D, S10-6), the same on the
 * website and in the app: the parent, or a teen on their own login, enters
 * the class code, sees the school and class, consents, and is linked.
 */
final class SchoolLinkController extends Controller
{
    public function __construct(private readonly SchoolHub $hub) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => ['school' => $this->hub->current($learner), 'can_change' => $this->hub->canLink($request->user(), $learner),
            'consent' => ['description' => ConsentPurpose::SchoolSharing->description(), 'explanation' => ConsentPurpose::SchoolSharing->explanation()]]]);
    }

    public function lookup(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->authorizeLink($request, $learner);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        ['class' => $class, 'school' => $school] = $this->hub->lookup((string) $data['code']);

        return response()->json(['data' => ['school' => $school->name, 'class' => $class->name, 'grade' => $class->grade?->name, 'learner_grade' => $learner->grade?->name]]);
    }

    public function link(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->authorizeLink($request, $learner);
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'consent' => ['accepted']]);
        $this->hub->link($learner, (string) $data['code'], $this->user($request), $request);

        return response()->json(['data' => ['school' => $this->hub->current($learner)]], 201);
    }

    public function leave(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->authorizeLink($request, $learner);
        $this->hub->leave($learner, $this->user($request));

        return response()->json(['data' => ['school' => null]]);
    }

    private function authorizeLink(Request $request, LearnerProfile $learner): void
    {
        abort_unless($this->hub->canLink($request->user(), $learner), 403, 'Only a parent, or a teen on their own login, can change school links.');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
