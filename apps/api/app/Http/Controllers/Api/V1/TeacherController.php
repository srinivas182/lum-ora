<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Role;
use App\Domain\Teachers\TeacherOnboarding;
use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** A teacher's own application (Sprint 16B): the same on the website and the app. */
final class TeacherController extends Controller
{
    public function __construct(private readonly TeacherOnboarding $onboarding) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->teacher($request);

        return response()->json(['data' => $this->payload($user)]);
    }

    public function save(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $this->onboarding->saveProfile($this->onboarding->profile($user), $request->all());

        return response()->json(['data' => $this->payload($user)]);
    }

    public function upload(Request $request, string $kind): JsonResponse
    {
        $user = $this->teacher($request);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422, 'Choose a file.');
        $this->onboarding->upload($this->onboarding->profile($user), $kind, $file);

        return response()->json(['data' => $this->payload($user)], 201);
    }

    public function submit(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $this->onboarding->submit($this->onboarding->profile($user));

        return response()->json(['data' => $this->payload($user)]);
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        return [
            'profile' => $this->onboarding->view($this->onboarding->profile($user)),
            'options' => [
                'subjects' => Subject::query()->where('code', 'not like', 'ELDA_%')->get(['code', 'name'])->sortBy('name')->values()->map(fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name]),
                'grades' => Grade::query()->orderBy('sort')->get(['code', 'name'])->map(fn (Grade $g): array => ['code' => $g->code, 'name' => $g->name]),
                'languages' => TeacherOnboarding::LANGUAGES,
                'provinces' => config('lumora.provinces'),
                'rate' => $this->onboarding->rateRange(),
                'max_mb' => TeacherOnboarding::MAX_BYTES / 1024 / 1024,
            ],
        ];
    }

    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasRole(Role::Teacher->value), 403);

        return $user;
    }
}
