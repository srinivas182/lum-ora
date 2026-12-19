<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Lum\Glossary;
use App\Models\Subject;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds a subject's home-language glossary in the background (Sprint 6B). */
final class BuildGlossary implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(public readonly int $subjectId, public readonly string $language) {}

    public function handle(Glossary $glossary): void
    {
        $subject = Subject::query()->find($this->subjectId);
        if ($subject !== null) {
            $result = $glossary->build($subject, $this->language);
            activity('content')->performedOn($subject)->event('glossary_built')->withProperties($result + ['language' => $this->language])->log('Glossary built');
        }
    }
}
