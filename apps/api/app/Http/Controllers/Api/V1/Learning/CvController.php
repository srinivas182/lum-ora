<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Cv\DigitalCv;
use App\Domain\Learners\LearnerSession;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The digital CV (Sprint 16A): ages 13+. Parents can see and download it;
 * only the learner edits it and makes share links.
 */
final class CvController extends Controller
{
    public function __construct(private readonly DigitalCv $cv) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->cv->allowed($learner), 404);

        return response()->json(['data' => [
            'cv' => $this->cv->editable($learner), 'document' => $this->cv->document($learner), 'links' => $this->cv->links($learner),
            'can_edit' => LearnerSession::isLearner($request->user(), $learner), 'contact_allowed' => $learner->age() >= DigitalCv::CONTACT_AGE,
            'sections' => DigitalCv::SECTIONS, 'link_days' => DigitalCv::LINK_DAYS,
        ]]);
    }

    public function save(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->owner($request, $learner);
        $this->cv->save($learner, $request->all());

        return response()->json(['data' => ['cv' => $this->cv->editable($learner), 'document' => $this->cv->document($learner)]]);
    }

    public function pdf(LearnerProfile $learner): Response
    {
        Gate::authorize('view', $learner);
        abort_unless($this->cv->allowed($learner), 404);

        return response($this->cv->pdf($learner), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$this->cv->filename($learner).'"', 'Cache-Control' => 'no-store']);
    }

    public function createLink(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->owner($request, $learner);
        $days = (int) $request->validate(['days' => ['required', 'integer']])['days'];

        return response()->json(['data' => $this->cv->createLink($learner, $days)], 201);
    }

    public function revokeLink(Request $request, LearnerProfile $learner, int $link): JsonResponse
    {
        $this->owner($request, $learner);
        $this->cv->revoke($learner, $link);

        return response()->json(['data' => ['links' => $this->cv->links($learner)]]);
    }

    private function owner(Request $request, LearnerProfile $learner): void
    {
        Gate::authorize('personalise', $learner);
        abort_unless($this->cv->allowed($learner), 404);
        abort_unless(LearnerSession::isLearner($request->user(), $learner), 403, 'Only you can change your CV.');
    }
}
