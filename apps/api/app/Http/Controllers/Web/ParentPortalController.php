<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Http\Resources\LearnerResource;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parent portal pages. Pages get their first data as props and make changes
 * through /api/v1 (session cookie), then reload.
 */
final class ParentPortalController extends Controller
{
    public function home(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('parent/Home', [
            'account' => (new AccountResource($user))->resolve($request),
            'closed' => LearnerResource::collection($user->learners()->onlyTrashed()->where('deleted_at', '>', now()->subDays(LearnerProfile::RESTORE_DAYS))->get())->resolve($request),
            'grades' => Grade::query()->orderBy('sort')->get(['code', 'name', 'typical_age']),
            'languages' => config('lumora.languages'),
        ]);
    }

    public function child(Request $request, LearnerProfile $learner): Response
    {
        Gate::authorize('manage', $learner);

        return Inertia::render('parent/Child', [
            'learner' => (new LearnerResource($learner->load('grade')))->resolve($request),
            'grades' => Grade::query()->orderBy('sort')->get(['code', 'name', 'typical_age']),
            'languages' => config('lumora.languages'),
        ]);
    }

    public function account(Request $request): Response
    {
        return Inertia::render('parent/Account', [
            'account' => (new AccountResource($this->user($request)))->resolve($request),
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
