<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Strengths\SparkCards;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Spark Cards (Sprint 7D, spec §5): the parent of a child aged 1–7. */
final class SparkCardsController extends Controller
{
    public function __construct(private readonly SparkCards $sparks) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $language = $this->language($request);

        return response()->json(['data' => [
            'eligible' => $this->sparks->eligible($learner),
            'cards' => $this->sparks->thisWeek($learner, $language),
            'noticed' => $this->sparks->noticed($learner, $language),
        ]]);
    }

    public function answer(Request $request, LearnerProfile $learner, string $answer): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate(['answer' => ['required', 'in:yes,no,not_sure'], 'channel' => ['nullable', 'in:app,web']]);
        $user = $request->user();
        abort_unless($this->sparks->answer($learner, $answer, $data['answer'], $user instanceof User ? $user : null, $data['channel'] ?? 'app'), 404);

        return response()->json(['data' => ['noticed' => $this->sparks->noticed($learner, $this->language($request))]]);
    }

    private function language(Request $request): string
    {
        $lang = $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? null;
        $user = $request->user();

        return is_string($lang) ? $lang : ($user instanceof User && $user->locale === 'zu' ? 'zu' : 'en');
    }
}
