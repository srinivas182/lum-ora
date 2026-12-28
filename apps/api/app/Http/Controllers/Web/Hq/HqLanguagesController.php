<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Speech\SpeechService;
use App\Domain\Speech\SpeechToText;
use App\Domain\Speech\VoiceLanguages;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * HQ → Languages (Sprint 24A, S24-1, S24-2, S24-4): voice stages, the QA
 * checklist with in-page tests (read-aloud, voice question, Lum reply),
 * testers, and reviewers' flags.
 */
final class HqLanguagesController extends Controller
{
    public function __construct(private readonly VoiceLanguages $voices) {}

    public function index(): Response
    {
        Gate::authorize('hq.languages');

        return Inertia::render('hq/Languages', [
            'languages' => $this->voices->overview(),
            'checks' => VoiceLanguages::CHECKS,
            'flags' => DB::table('language_flags')->where('status', 'open')->latest('id')->limit(200)->get(['uuid', 'language', 'kind', 'text', 'suggestion', 'created_at']),
            'glossary' => DB::table('glossary_terms')->whereIn('language', array_keys(VoiceLanguages::NAMES))->where('status', 'active')->select('language', DB::raw('count(*) as n'))->groupBy('language')->pluck('n', 'language'),
        ]);
    }

    public function stage(Request $request, string $code): RedirectResponse
    {
        Gate::authorize('hq.languages');
        $data = $request->validate(['stage' => ['required', Rule::in(VoiceLanguages::STAGES)], 'notes' => ['nullable', 'string', 'max:1000']]);
        $this->voices->setStage($code, $data['stage'], $this->user($request), $data['notes'] ?? null);

        return back()->with('status', VoiceLanguages::name($code).': '.$data['stage'].'.');
    }

    public function check(Request $request, string $code): RedirectResponse
    {
        Gate::authorize('hq.languages');
        $data = $request->validate(['check' => ['required', Rule::in(array_keys(VoiceLanguages::CHECKS))], 'passed' => ['required', 'boolean']]);
        $this->voices->tick($code, $data['check'], (bool) $data['passed'], $this->user($request));

        return back();
    }

    public function testers(Request $request, string $code): RedirectResponse
    {
        Gate::authorize('hq.languages');
        abort_unless(isset(VoiceLanguages::NAMES[$code]), 404);
        $data = $request->validate(['learner' => ['required', 'uuid'], 'remove' => ['sometimes', 'boolean']]);
        $learner = LearnerProfile::query()->where('uuid', $data['learner'])->firstOrFail();
        if (! empty($data['remove'])) {
            DB::table('voice_language_testers')->where('language', $code)->where('learner_profile_id', $learner->id)->delete();
            if ($learner->voice_language === $code && $this->voices->stage($code) !== 'live') {
                $learner->forceFill(['voice_language' => null])->save();
            }
        } else {
            DB::table('voice_language_testers')->insertOrIgnore(['language' => $code, 'learner_profile_id' => $learner->id, 'added_by' => $this->user($request)->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        activity('languages')->causedBy($this->user($request))->performedOn($learner)->withProperties(['language' => $code, 'removed' => ! empty($data['remove'])])->event('voice_tester')->log('Voice language tester changed');

        return back();
    }

    /** In-page test 1: a sample phrase in the language's voice (only the fixed samples are spoken). */
    public function sample(Request $request, string $code, SpeechService $speech): JsonResponse
    {
        Gate::authorize('hq.languages');
        $i = (int) $request->validate(['i' => ['required', 'integer', 'min:0', 'max:5']])['i'];
        $text = VoiceLanguages::SAMPLES[$code][$i] ?? abort(404);
        $url = $speech->clipUrl($text, $code);

        return response()->json(['data' => $url === null ? ['source' => 'device', 'text' => $text] : ['source' => 'server', 'url' => $url, 'text' => $text]]);
    }

    /** In-page test 2: a recorded voice question, transcribed in the language. */
    public function listen(Request $request, string $code, SpeechToText $stt): JsonResponse
    {
        Gate::authorize('hq.languages');
        abort_unless(isset(VoiceLanguages::NAMES[$code]), 404);
        $data = $request->validate(['audio' => ['required', 'file', 'max:1024'], 'format' => ['required', 'in:webm,wav']]);
        try {
            return response()->json(['data' => ['text' => $stt->transcribe((string) file_get_contents((string) $data['audio']->getRealPath()), $data['format'], $code)]]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The speech service couldn’t transcribe that. Check HQ → Integrations.'], 422);
        }
    }

    /** In-page test 3: how Lum would reply in the language. */
    public function reply(Request $request, string $code, AiGateway $ai): JsonResponse
    {
        Gate::authorize('hq.languages');
        abort_unless(isset(VoiceLanguages::NAMES[$code]), 404);
        $q = (string) $request->validate(['question' => ['required', 'string', 'min:3', 'max:300']])['question'];
        $name = VoiceLanguages::name($code);
        try {
            $r = $ai->complete(AiRequest::single('tutor_review', "You are Lumi, a friendly learning coach for South African learners aged 8–13. Reply in {$name} as spoken by South African learners, in at most 4 short sentences. Keep numbers in digits.", $q, false, 400));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'No AI provider answered. Check HQ → Integrations.'], 422);
        }

        return response()->json(['data' => ['reply' => trim($r->text), 'model' => $r->model]]);
    }

    public function flag(Request $request): RedirectResponse
    {
        Gate::authorize('hq.languages');
        $data = $request->validate(['language' => ['required', Rule::in(array_keys(VoiceLanguages::NAMES + VoiceLanguages::BUILT_IN))], 'kind' => ['required', Rule::in(['phrase', 'glossary', 'lum', 'screen'])],
            'text' => ['required', 'string', 'max:300'], 'suggestion' => ['nullable', 'string', 'max:300']]);
        DB::table('language_flags')->insert($data + ['uuid' => (string) Str::uuid(), 'status' => 'open', 'created_by' => $this->user($request)->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Flag saved.');
    }

    public function resolve(Request $request, string $uuid): RedirectResponse
    {
        Gate::authorize('hq.languages');
        DB::table('language_flags')->where('uuid', $uuid)->update(['status' => 'resolved', 'resolved_by' => $this->user($request)->id, 'resolved_at' => now(), 'updated_at' => now()]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
