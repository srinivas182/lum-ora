<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Consent\ConsentSource;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Consent & Privacy Centre: each purpose per child, changeable, with full history. */
final class ConsentController extends Controller
{
    public function __construct(private readonly ConsentLedger $ledger) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);

        $locale = in_array($request->query('locale'), ['en', 'zu'], true) ? (string) $request->query('locale') : 'en';
        $texts = ConsentText::query()->where('policy_version', ConsentLedger::POLICY_VERSION)
            ->whereIn('locale', array_unique([$locale, 'en']))->get()
            ->sortBy(fn (ConsentText $t) => $t->locale === $locale ? 0 : 1)
            ->unique(fn (ConsentText $t) => $t->purpose->value)
            ->keyBy(fn (ConsentText $t) => $t->purpose->value);

        $purposes = array_map(function (ConsentPurpose $purpose) use ($learner, $texts): array {
            $latest = $this->ledger->latest($learner, $purpose);
            $text = $texts->get($purpose->value);

            return [
                'purpose' => $purpose->value,
                'required' => $purpose->isRequired(),
                'granted' => $this->ledger->isGranted($learner, $purpose),
                'title' => $text->title ?? $purpose->description(),
                'body' => $text->body ?? $purpose->explanation(),
                'is_draft' => $text === null || $text->is_draft,
                'changed_at' => $latest?->recorded_at?->toIso8601String(),
                'policy_version' => $latest?->policy_version,
            ];
        }, ConsentPurpose::cases());

        return response()->json([
            'policy_version' => ConsentLedger::POLICY_VERSION,
            'needs_reconsent' => $this->ledger->needsReconsent($learner),
            'purposes' => $purposes,
        ]);
    }

    public function store(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate([
            'purpose' => ['required', Rule::enum(ConsentPurpose::class)],
            'granted' => ['required', 'boolean'],
            'reconsent' => ['sometimes', 'boolean'],
        ]);
        $purpose = ConsentPurpose::from($data['purpose']);

        if ($purpose->isRequired() && ! $data['granted']) {
            throw ValidationException::withMessages(['purpose' => 'To withdraw this consent, close the profile instead.']);
        }

        /** @var User $user */
        $user = $request->user();
        $this->ledger->record($learner, $learner->guardian, $purpose, (bool) $data['granted'], $request,
            ! empty($data['reconsent']) ? ConsentSource::Reconsent : ConsentSource::Centre, $user);

        return $this->index($request, $learner);
    }

    public function history(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);

        return response()->json([
            'data' => $this->ledger->history($learner)->map(fn (Consent $c): array => [
                'purpose' => $c->purpose->value,
                'title' => $c->purpose->description(),
                'granted' => $c->granted,
                'policy_version' => $c->policy_version,
                'recorded_at' => $c->recorded_at->toIso8601String(),
                'channel' => $c->channel,
                'source' => $c->source,
                'changed_by' => $c->changedBy?->name,
            ])->values(),
        ]);
    }
}
