<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Learners\LearnerSession;
use App\Domain\Simulations\CareerSimulations;
use App\Http\Controllers\Controller;
use App\Models\CareerSimulation;
use App\Models\LearnerProfile;
use App\Models\SimulationRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Career simulations (Sprint 13B). Anyone who can see the learner can see
 * the list; playing happens in the learner's own session, like the games.
 */
final class SimulationsController extends Controller
{
    public function __construct(private readonly CareerSimulations $sims) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => ['simulations' => $this->sims->list($learner, $this->lang($request, $learner))]]);
    }

    public function show(Request $request, LearnerProfile $learner, CareerSimulation $simulation): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->sims->availableTo($simulation, $learner), 404);
        $data = $this->sims->show($simulation, $learner, $this->lang($request, $learner));
        $data['can_play'] = LearnerSession::isLearner($request->user(), $learner);
        // Voice role-play follows the same grown-up permission as Lum AI voice.
        $data['voice'] = app(ConsentLedger::class)->isGranted($learner, ConsentPurpose::VoiceInput);

        return response()->json(['data' => $data]);
    }

    public function start(Request $request, LearnerProfile $learner, CareerSimulation $simulation): JsonResponse
    {
        $this->player($request, $learner);
        abort_unless($this->sims->availableTo($simulation, $learner), 404);

        return response()->json(['data' => $this->sims->runView($this->sims->start($simulation, $learner))], 201);
    }

    public function scene(Request $request, LearnerProfile $learner, SimulationRun $run): JsonResponse
    {
        $this->own($request, $learner, $run);
        $this->sims->moveTo($run, (int) $request->validate(['scene' => ['required', 'integer', 'min:0', 'max:40']])['scene']);

        return response()->json(['data' => $this->sims->runView($run)]);
    }

    public function choose(Request $request, LearnerProfile $learner, SimulationRun $run): JsonResponse
    {
        $this->own($request, $learner, $run);
        $data = $request->validate(['scene' => ['required', 'integer', 'min:0', 'max:40'], 'option' => ['required', 'integer', 'min:0', 'max:5']]);

        return response()->json(['data' => $this->sims->choose($run, (int) $data['scene'], (int) $data['option'], $this->lang($request, $learner))]);
    }

    public function say(Request $request, LearnerProfile $learner, SimulationRun $run): JsonResponse
    {
        $this->own($request, $learner, $run);
        $data = $request->validate(['scene' => ['required', 'integer', 'min:0', 'max:40'], 'text' => ['required', 'string', 'max:500'], 'input' => ['sometimes', 'in:text,voice']]);

        return response()->json(['data' => $this->sims->say($run, (int) $data['scene'], (string) $data['text'], $this->lang($request, $learner))]);
    }

    public function finish(Request $request, LearnerProfile $learner, SimulationRun $run): JsonResponse
    {
        $this->own($request, $learner, $run);
        $data = $request->validate(['reflection' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->sims->finish($run, (string) ($data['reflection'] ?? ''))]);
    }

    private function player(Request $request, LearnerProfile $learner): void
    {
        Gate::authorize('personalise', $learner);
        abort_unless(LearnerSession::isLearner($request->user(), $learner), 403, 'Simulations are played in the learner’s own session.');
    }

    private function own(Request $request, LearnerProfile $learner, SimulationRun $run): void
    {
        $this->player($request, $learner);
        abort_unless($run->learner_profile_id === $learner->id, 404);
    }

    private function lang(Request $request, LearnerProfile $learner): string
    {
        $lang = $request->query('lang', $learner->guardian->locale);

        return $lang === 'zu' ? 'zu' : 'en';
    }
}
