<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Speech\VoiceLanguages;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Sprint 24A (S24-3): the learner's voice language, chosen by the learner or a parent on web and app. */
final class VoiceLanguageController extends Controller
{
    public function __construct(private readonly VoiceLanguages $voices) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => ['chosen' => $learner->voice_language, 'resolved' => $this->voices->resolve($learner), 'options' => $this->voices->optionsFor($learner)]]);
    }

    public function update(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate(['language' => ['present', 'nullable', 'string', 'max:4']]);
        $this->voices->choose($learner, $data['language']);
        activity('languages')->performedOn($learner)->causedBy($request->user())->withProperties(['language' => $data['language']])->event('voice_language_chosen')->log('Voice language chosen');

        return $this->show($learner->refresh());
    }
}
