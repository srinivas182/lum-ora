<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** HQ routes: an active staff account that has completed two-factor enrolment. */
final class EnsureHqStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return redirect()->guest('/hq/sign-in');
        }

        if (! $user->hasAnyRole(Role::staffValues()) || $user->status !== 'active' || $user->two_factor_confirmed_at === null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect('/hq/sign-in')->with('status', 'HQ is for Lumora staff with two-factor sign-in.');
        }

        return $next($request);
    }
}
