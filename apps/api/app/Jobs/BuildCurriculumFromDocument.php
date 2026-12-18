<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Curriculum\CurriculumBuilder;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/** Reads an uploaded DBE document with the AI (S3-8). The upload is deleted afterwards. */
final class BuildCurriculumFromDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public int $gradeId, public int $subjectId, public string $path, public string $fileName, public ?int $userId) {}

    public function handle(CurriculumBuilder $builder): void
    {
        $bytes = Storage::disk('local')->get($this->path);
        if ($bytes === null) {
            return;
        }
        $builder->fromDocument(
            Grade::query()->findOrFail($this->gradeId),
            Subject::query()->findOrFail($this->subjectId),
            $bytes,
            $this->fileName,
            $this->userId !== null ? User::query()->find($this->userId) : null,
        );
        Storage::disk('local')->delete($this->path);
    }
}
