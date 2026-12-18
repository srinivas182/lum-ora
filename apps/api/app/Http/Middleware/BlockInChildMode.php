<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While a child is learning on this browser, grown-up pages send them back to their world. */
final class BlockInChildMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (User::webChildMode() !== null) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Ask a grown-up to unlock this.', 'reason' => 'child_mode'], 403)
                : redirect('/learn/home');
        }

        return $next($request);
    }
}
