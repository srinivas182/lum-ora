<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Learners\AgeWorld;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Public app metadata the learner app reads at start-up. */
final class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'name' => 'Lumora',
                'version' => config('lumora.version'),
                'worlds' => array_map(fn (AgeWorld $w): array => $w->toArray(), AgeWorld::cases()),
            ],
        ]);
    }
}
