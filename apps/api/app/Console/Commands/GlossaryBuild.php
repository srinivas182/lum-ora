<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\BuildGlossary;
use App\Models\Subject;
use Illuminate\Console\Command;

/** Queues glossary builds for every subject with published lessons (or one subject by code). */
final class GlossaryBuild extends Command
{
    protected $signature = 'glossary:build {subject? : subject code} {--language=zu}';

    protected $description = 'Build home-language glossaries (two-model checked) from published lessons';

    public function handle(): int
    {
        $subjects = Subject::query()->when($this->argument('subject'), fn ($q, $code) => $q->where('code', $code))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('topics')->join('content_chunks', 'content_chunks.topic_id', '=', 'topics.id')->whereColumn('topics.subject_id', 'subjects.id'))
            ->get();
        foreach ($subjects as $subject) {
            BuildGlossary::dispatch($subject->id, (string) $this->option('language'));
        }
        $this->info("Queued {$subjects->count()} glossaries.");

        return self::SUCCESS;
    }
}
