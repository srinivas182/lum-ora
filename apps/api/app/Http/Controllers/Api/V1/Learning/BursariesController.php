<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Bursaries\Bursaries;
use App\Http\Controllers\Controller;
use App\Models\Bursary;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The bursary finder (Sprint 15): for learners aged 13–18 and their parents. */
final class BursariesController extends Controller
{
    public function __construct(private readonly Bursaries $bursaries) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->bursaries->allowed($learner), 404);
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'field' => ['nullable', Rule::in(Bursaries::FIELDS)],
            'province' => ['nullable', Rule::in(array_keys((array) config('lumora.provinces')))],
            'level' => ['nullable', Rule::in(['university', 'tvet'])],
            'cover' => ['nullable', Rule::in(Bursaries::COVERS)],
            'deadline' => ['nullable', Rule::in(array_merge(array_keys(Bursaries::DEADLINES), ['rolling']))],
            'saved' => ['nullable', 'boolean'],
        ]);
        $f['saved'] = $request->boolean('saved');

        return response()->json(['data' => $this->bursaries->search($learner, $f) + [
            'options' => ['fields' => Bursaries::FIELDS, 'covers' => Bursaries::COVERS, 'provinces' => config('lumora.provinces'), 'deadlines' => array_merge(array_keys(Bursaries::DEADLINES), ['rolling'])],
        ]]);
    }

    public function save(Request $request, LearnerProfile $learner, Bursary $bursary): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($this->bursaries->allowed($learner), 404);
        $this->bursaries->setSaved($learner, $bursary, $request->isMethod('post'));

        return response()->json(['data' => ['saved' => $request->isMethod('post')]]);
    }
}
