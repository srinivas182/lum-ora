<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Discovery\DiscoveryPlayer;
use App\Http\Controllers\Controller;
use App\Models\DiscoveryActivity;
use App\Models\DiscoveryAttempt;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Discovery activities (Sprint 7B, spec §5): the child's own session, a teen
 * or the parent playing with a young child. Answers feed the Strength Map.
 */
final class DiscoveryController extends Controller
{
    public function __construct(private readonly DiscoveryPlayer $player) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);

        return response()->json(['data' => $this->player->listFor($learner, $this->language($request, $learner))]);
    }

    public function start(Request $request, LearnerProfile $learner, DiscoveryActivity $activity): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $attempt = $this->player->start($learner, $activity);

        return response()->json(['data' => ['attempt' => $attempt->uuid, 'answered' => $this->answered($attempt)] + $this->player->show($activity, $this->language($request, $learner), $attempt->uuid)], 201);
    }

    public function answer(Request $request, LearnerProfile $learner, DiscoveryAttempt $attempt): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($attempt->learner_profile_id === $learner->id, 404);
        $data = $request->validate(['item' => ['required', 'integer'], 'option' => ['nullable', 'integer', 'required_without:response'], 'response' => ['nullable', 'array', 'required_without:option']]);

        return response()->json(['data' => $this->player->answer($learner, $attempt, (int) $data['item'], isset($data['option']) ? (int) $data['option'] : null, $this->language($request, $learner), $data['response'] ?? null)]);
    }

    public function finish(Request $request, LearnerProfile $learner, DiscoveryAttempt $attempt): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($attempt->learner_profile_id === $learner->id, 404);

        return response()->json(['data' => $this->player->finish($learner, $attempt, $this->language($request, $learner))]);
    }

    private function language(Request $request, LearnerProfile $learner): string
    {
        $lang = $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? null;

        return is_string($lang) ? $lang : ($learner->home_language === 'zu' ? 'zu' : 'en');
    }

    /** @return list<int> items already answered (to resume) */
    private function answered(DiscoveryAttempt $attempt): array
    {
        return DB::table('discovery_responses')->where('discovery_attempt_id', $attempt->id)->pluck('discovery_item_id')->map(fn ($id): int => (int) $id)->values()->all();
    }
}
