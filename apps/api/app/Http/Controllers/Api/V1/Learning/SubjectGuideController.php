<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Careers\SubjectGuide;
use App\Domain\Learners\AgeWorld;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The Grade 9 subject-choice guide (Sprint 14B): for learners aged 8–18 and their parents. */
final class SubjectGuideController extends Controller
{
    public function __construct(private readonly SubjectGuide $guide) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);

        return response()->json(['data' => $this->guide->options($learner, $this->lang($request, $learner))]);
    }

    public function compare(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
        $data = $request->validate([
            'combos' => ['required', 'array', 'min:1', 'max:3'],
            'combos.*.maths' => ['required', Rule::in(SubjectGuide::MATHS)],
            'combos.*.electives' => ['required', 'array', 'size:3'],
            'combos.*.electives.*' => ['required', Rule::in(SubjectGuide::ELECTIVES)],
            'careers' => ['required', 'array', 'min:1', 'max:12'],
            'careers.*' => ['string', 'max:120'],
        ]);

        foreach ($data['combos'] as $i => $combo) {
            if (count(array_unique($combo['electives'])) !== 3) {
                throw ValidationException::withMessages(["combos.{$i}.electives" => 'Choose three different subjects.']);
            }
        }

        return response()->json(['data' => ['combos' => $this->guide->compare(array_values($data['combos']), array_values($data['careers']), $this->lang($request, $learner))]]);
    }

    private function lang(Request $request, LearnerProfile $learner): string
    {
        return $request->query('lang', $learner->guardian->locale) === 'zu' ? 'zu' : 'en';
    }
}
