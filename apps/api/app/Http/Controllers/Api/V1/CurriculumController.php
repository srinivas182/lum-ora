<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\Phase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/** Public curriculum structure (phases, grades, subjects) for onboarding. */
final class CurriculumController extends Controller
{
    public function phases(): JsonResponse
    {
        $data = Cache::remember('api.v1.curriculum.phases', now()->addHour(), fn (): array => Phase::query()
            ->orderBy('sort')
            ->with('grades:id,phase_id,code,name,typical_age,sort')
            ->get(['id', 'code', 'name', 'sort'])
            ->map(fn (Phase $p): array => [
                'code' => $p->code,
                'name' => $p->name,
                'grades' => $p->grades->map(fn (Grade $g): array => ['code' => $g->code, 'name' => $g->name, 'typical_age' => $g->typical_age])->values()->all(),
            ])->all());

        return response()->json(['data' => $data]);
    }

    public function subjects(Grade $grade): JsonResponse
    {
        $subjects = $grade->subjects()->where('is_active', true)->orderBy('kind')->orderBy('name')->get();

        return response()->json([
            'data' => $subjects->map(fn ($s): array => [
                'code' => $s->code,
                'name' => $s->name,
                'kind' => $s->kind,
                'language' => $s->language,
                'language_level' => $s->language_level,
                'compulsory' => (bool) $s->pivot?->getAttribute('is_compulsory'),
            ])->values()->all(),
        ]);
    }
}
