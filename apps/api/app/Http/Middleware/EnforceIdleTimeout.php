<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Platform\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a portal user out after a period without activity: 2 hours for
 * parents and 30 minutes for HQ staff by default (HQ → Settings).
 * Usage: ->middleware('idle:parent') or ->middleware('idle:staff').
 */
final class EnforceIdleTimeout
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function handle(Request $request, Closure $next, string $audience = 'parent'): Response
    {
        if (Auth::guard('web')->check() && $request->hasSession()) {
            $minutes = $this->settings->int($audience === 'staff' ? 'staff_session_idle_minutes' : 'parent_session_idle_minutes');
            $key = "last_activity.{$audience}";
            $last = (int) $request->session()->get($key, now()->getTimestamp());

            if (now()->getTimestamp() - $last > $minutes * 60) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $target = $audience === 'staff' ? '/hq/sign-in' : '/sign-in';

                return $request->expectsJson()
                    ? response()->json(['message' => 'You were signed out after a period of inactivity.', 'reason' => 'idle_timeout'], 401)
                    : redirect($target)->with('status', 'You were signed out after a period of inactivity.');
            }

            $request->session()->put($key, now()->getTimestamp());
        }

        return $next($request);
    }
}
