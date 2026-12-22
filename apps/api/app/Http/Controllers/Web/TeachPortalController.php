<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Access\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The teacher portal on the website (Sprint 16B). */
final class TeachPortalController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasAnyRole([Role::Teacher->value, Role::Mentor->value])) {
            return redirect('/sign-in');
        }

        return Inertia::render('teach/Apply', ['name' => $user->name, 'kind' => $user->hasRole(Role::Mentor->value) ? 'mentor' : 'teacher']);
    }

    /** The live lesson room for the teacher (Sprint 17C). */
    public function room(Request $request, string $lesson): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasAnyRole([Role::Teacher->value, Role::Mentor->value])) {
            return redirect('/sign-in');
        }

        return Inertia::render('teach/LessonRoom', ['lessonUuid' => $lesson, 'name' => $user->name]);
    }
}
