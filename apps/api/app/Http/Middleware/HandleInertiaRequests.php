<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => $user instanceof User ? [
                'name' => $user->name,
                'locale' => $user->locale ?? 'en',
                'roles' => $user->getRoleNames()->values(),
                'can' => [
                    'integrations' => Gate::forUser($user)->allows('hq.integrations'),
                    'staff' => Gate::forUser($user)->allows('hq.staff'),
                    'settings' => Gate::forUser($user)->allows('hq.settings'),
                    'plans' => Gate::forUser($user)->allows('hq.plans'),
                    'curriculum' => Gate::forUser($user)->allows('hq.curriculum'),
                    'content' => Gate::forUser($user)->allows('hq.content'),
                    'content_edit' => Gate::forUser($user)->allows('hq.content.edit'),
                    'grants' => Gate::forUser($user)->allows('hq.grants'),
                    'payments' => Gate::forUser($user)->allows('hq.payments'),
                    'refunds' => Gate::forUser($user)->allows('hq.refunds'),
                    'families' => Gate::forUser($user)->allows('hq.families'),
                    'audit' => Gate::forUser($user)->allows('hq.audit'),
                    'schools' => Gate::forUser($user)->allows('hq.schools'),
                    'teachers' => Gate::forUser($user)->allows('hq.teachers'),
                    'partners' => Gate::forUser($user)->allows('hq.partners'),
                    'sponsors' => Gate::forUser($user)->allows('hq.sponsors'),
                    'languages' => Gate::forUser($user)->allows('hq.languages'),
                    'safety' => Gate::forUser($user)->allows('hq.safety'),
                    'insights' => Gate::forUser($user)->allows('hq.insights'),
                    'ai' => Gate::forUser($user)->allows('hq.ai') || Gate::forUser($user)->allows('hq.safety'),
                ],
            ] : null,
            'links' => ['learner_app' => '/learn'],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
