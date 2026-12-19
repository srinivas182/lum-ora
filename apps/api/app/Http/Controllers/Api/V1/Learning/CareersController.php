<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Careers\CareerMatcher;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Careers in Explore (Sprint 8C, spec §5): the child's session, a teen, or
 * the parent can look; only the learner (child session or teen) saves.
 */
final class CareersController extends Controller
{
    public function __construct(private readonly CareerMatcher $careers) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $data = $request->validate(['lang' => ['nullable', 'in:en,zu'], 'all' => ['nullable', 'boolean'], 'area' => ['nullable', 'string', 'max:32'], 'q' => ['nullable', 'string', 'max:60']]);
        $lang = $this->lang($learner, $data['lang'] ?? null);
        if ($request->boolean('all')) {
            return response()->json(['data' => ['careers' => $this->careers->browse($learner, $lang, $data['area'] ?? null, $data['q'] ?? null)]]);
        }

        return response()->json(['data' => $this->careers->overview($learner, $lang) + ['can_save' => $this->canSave($request, $learner)]]);
    }

    public function show(Request $request, LearnerProfile $learner, Career $career): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($career->status === 'published', 404);
        $lang = $this->lang($learner, $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? null);

        return response()->json(['data' => $this->careers->page($learner, $career, $lang) + ['can_save' => $this->canSave($request, $learner)]]);
    }

    public function save(Request $request, LearnerProfile $learner, Career $career): JsonResponse
    {
        abort_unless($this->canSave($request, $learner), 403);
        abort_unless($career->status === 'published', 404);
        $on = $request->isMethod('post');
        $this->careers->save($learner, $career, $on);

        return response()->json(['data' => ['saved' => $on]]);
    }

    public function helpers(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $lang = $this->lang($learner, $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? null);

        return response()->json(['data' => ['helpers' => $this->careers->helpers($lang)]]);
    }

    /** Saving is the learner's own choice: a teen, or a child session (not the parent's own login). */
    private function canSave(Request $request, LearnerProfile $learner): bool
    {
        $user = $request->user();
        if ($user === null || ! Gate::allows('personalise', $learner)) {
            return false;
        }

        return $learner->user_id === $user->id || $user->canUseAbility('learner:'.$learner->uuid) && ! $user->canUseAbility('guardian');
    }

    private function lang(LearnerProfile $learner, ?string $lang): string
    {
        return $lang ?? ($learner->home_language === 'zu' ? 'zu' : 'en');
    }
}
