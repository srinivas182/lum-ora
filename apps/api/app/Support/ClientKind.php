<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/** Which Lumora client made the request: the mobile app (bearer token / header) or the website. */
final class ClientKind
{
    public static function isApp(Request $request): bool
    {
        return $request->header('X-Lumora-Client') === 'app' || $request->bearerToken() !== null;
    }
}
