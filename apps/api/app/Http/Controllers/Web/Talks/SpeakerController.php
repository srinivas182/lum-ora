<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Talks;

use App\Domain\Talks\CareerTalks;
use App\Http\Controllers\Controller;
use App\Models\CareerTalk;
use App\Models\TalkQuestion;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The speaker's page (Sprint 22A), website only, reached with the private speaker link; no account needed. */
final class SpeakerController extends Controller
{
    public function __construct(private readonly CareerTalks $talks) {}

    public function show(string $token): Response
    {
        $t = $this->talk($token);

        return Inertia::render('talks/Speaker', ['token' => $token, 'talk' => $this->talks->view($t), 'opens_minutes' => CareerTalks::EARLY_MINUTES]);
    }

    public function join(string $token): JsonResponse
    {
        $t = $this->talk($token);
        activity('talks')->performedOn($t)->event('speaker_joined')->log('Speaker joined');

        return response()->json(['data' => $this->talks->joinHost($t, 'speaker', $t->speaker_name)]);
    }

    public function questions(string $token): JsonResponse
    {
        return response()->json(['data' => $this->talks->questions($this->talk($token), 'speaker')]);
    }

    public function answered(string $token, TalkQuestion $question): JsonResponse
    {
        $t = $this->talk($token);
        abort_unless($question->career_talk_id === $t->id && $question->status === 'approved', 404);
        $this->talks->moderate($question, 'answered', null);

        return response()->json(['data' => $this->talks->questions($t, 'speaker')]);
    }

    private function talk(string $token): CareerTalk
    {
        return $this->talks->byToken($token) ?? abort(404);
    }
}
