<?php

use App\Http\Middleware\BlockInChildMode;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\EnsureConsent;
use App\Http\Middleware\EnsureEntitled;
use App\Http\Middleware\EnsureHqStaff;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LearningTimeAllowed;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'consent' => EnsureConsent::class,
            'entitled' => EnsureEntitled::class,
            'idle' => EnforceIdleTimeout::class,
            'child.block' => BlockInChildMode::class,
            'learning.time' => LearningTimeAllowed::class,
            'hq' => EnsureHqStaff::class,
            'role' => RoleMiddleware::class,
        ]);
        // Web portals call /api/v1 with their session cookie (Sanctum SPA mode).
        $middleware->statefulApi();
        $middleware->trustProxies(at: '*');
        // Signed-in parents go to their portal, staff to HQ.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('hq', 'hq/*') ? '/hq/sign-in' : '/sign-in');
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->hasRole('parent') ? '/parent' : '/hq');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
