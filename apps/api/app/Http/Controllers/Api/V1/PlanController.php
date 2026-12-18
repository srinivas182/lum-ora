<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\ClientKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The plans and what each includes, for the comparison table on web and app. */
final class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $prices = ! ClientKind::isApp($request);

        return response()->json([
            'data' => Plan::query()->where('active', true)->orderBy('sort')->get()->map(fn (Plan $p): array => $p->toPublicArray($prices))->values(),
        ]);
    }
}
