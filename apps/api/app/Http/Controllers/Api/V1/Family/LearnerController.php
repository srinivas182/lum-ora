<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Identity\TokenIssuer;
use App\Domain\Learners\LearnerService;
use App\Domain\Learners\ParentInvitationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\LearnerResource;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A parent's children: add (siblings in one flow), edit, close, restore, open a child session. */
final class LearnerController extends Controller
{
    public function __construct(private readonly LearnerService $learners) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $this->user($request);
        abort_unless($user->canUseAbility('guardian'), 403);

        // ?closed=1: profiles closed in the last 30 days, which the parent can still restore.
        $query = $request->boolean('closed')
            ? $user->learners()->onlyTrashed()->where('deleted_at', '>', now()->subDays(LearnerProfile::RESTORE_DAYS))
            : $user->learners();

        return LearnerResource::collection($query->with('grade')->orderBy('date_of_birth')->get());
    }

    public function store(Request $request, ParentInvitationService $invitations): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('parent') && $user->canUseAbility('guardian'), 403);

        $data = $request->validate($this->rules() + [
            'consents' => ['required', 'array'],
            'consents.*' => ['boolean'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
            'invitation_token' => ['nullable', 'string', 'max:64'],
        ]);

        $invitation = null;
        if (! empty($data['invitation_token'])) {
            $invitation = $invitations->findOpen($data['invitation_token'])
                ?? throw ValidationException::withMessages(['invitation_token' => 'This invitation has expired or was already used.']);
        }

        $learner = $this->learners->create($user, [
            'first_name' => $data['first_name'],
            'date_of_birth' => $data['date_of_birth'],
            'grade_code' => $data['grade_code'] ?? null,
            'home_language' => $data['home_language'] ?? null,
            'consents' => array_map('boolval', (array) $data['consents']),
            'confirm_duplicate' => (bool) ($data['confirm_duplicate'] ?? false),
            'invitation' => $invitation,
        ], $request);

        return (new LearnerResource($learner->load('grade')))->response()->setStatusCode(201);
    }

    public function show(LearnerProfile $learner): LearnerResource
    {
        Gate::authorize('view', $learner);

        return new LearnerResource($learner->load('grade'));
    }

    public function update(Request $request, LearnerProfile $learner): LearnerResource
    {
        Gate::authorize('manage', $learner);

        $rules = array_map(fn (array $r): array => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->rules());
        $data = $request->validate($rules + ['display_name' => ['sometimes', 'nullable', 'string', 'max:80']]);

        return new LearnerResource($this->learners->update($learner, $this->user($request), $data)->load('grade'));
    }

    public function destroy(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $request->validate(['confirm_name' => ['required', 'string', Rule::in([$learner->first_name])]], ['confirm_name.in' => 'Type your child’s first name to confirm.']);

        $this->learners->close($learner, $this->user($request), $request);

        return response()->json(['message' => "{$learner->first_name}'s profile is closed. You can restore it within ".LearnerProfile::RESTORE_DAYS.' days.']);
    }

    public function restore(Request $request, LearnerProfile $learner): LearnerResource
    {
        Gate::authorize('manage', $learner);

        return new LearnerResource($this->learners->restore($learner, $this->user($request), $request)->load('grade'));
    }

    /** Opens a child's world on this device: a token limited to that one learner. */
    public function session(Request $request, LearnerProfile $learner, TokenIssuer $tokens): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate(['device_name' => ['nullable', 'string', 'max:80']]);

        return response()->json([
            'token' => $tokens->forChildSession($this->user($request), $learner, (string) ($data['device_name'] ?? '')),
            'learner' => new LearnerResource($learner->load('grade')),
        ], 201);
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:1', 'max:80', "regex:/^[\\pL\\pM' .-]+$/u"],
            'date_of_birth' => ['required', 'date_format:Y-m-d'],
            'grade_code' => ['nullable', 'string', 'max:8'],
            'home_language' => ['nullable', Rule::in(array_keys((array) config('lumora.languages')))],
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
