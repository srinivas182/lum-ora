<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/** The plans and what each includes, for the comparison table on web and app. */
final class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Plan::query()->where('active', true)->orderBy('sort')->get()->map(fn (Plan $p): array => $p->toPublicArray())->values(),
        ]);
    }
}
