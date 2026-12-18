<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Models\CurriculumVersion;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds Lumora's own Curriculum Map (S3-8).
 *
 * The AI reads a DBE CAPS document or Annual Teaching Plan for one subject
 * and grade and returns the topics per term. The draft is checked
 * automatically and goes live when the checks pass (no human review, per the
 * fully automatic content decision). CSV import uses the same path.
 */
final class CurriculumBuilder
{
    private const SYSTEM = <<<'TXT'
        You turn South African CAPS curriculum documents (DBE policy statements and Annual Teaching Plans) into a structured topic list.
        Work only from the document. Do not invent topics. Keep the document's order and term placement.
        For the requested subject and grade, return JSON:
        {"terms":[{"term":1,"topics":[{"title":"short learner-friendly title","weeks":2,"caps_reference":"section or page reference","summary":"one or two sentences on what the topic covers","outcomes":["what the learner can do afterwards", "..."]}]}]}
        Give 2 to 6 outcomes per topic as plain statements of what the learner can do.
        Merge revision and assessment weeks into the nearest topic rather than listing them as topics.
        TXT;

    public function __construct(private readonly AiGateway $ai) {}

    /** Reads a DBE PDF with the AI and saves the result as a new version. */
    public function fromDocument(Grade $grade, Subject $subject, string $pdfBytes, string $fileName, ?User $by): CurriculumVersion
    {
        $request = new AiRequest(
            purpose: 'curriculum_extract',
            system: self::SYSTEM,
            messages: [['role' => 'user', 'content' => "Subject: {$subject->name}\nGrade: {$grade->name}\nTerms in the year: {$this->terms($grade, $subject)}\nReturn the topic list as JSON."]],
            attachments: [['mime' => 'application/pdf', 'data' => base64_encode($pdfBytes), 'name' => $fileName]],
            maxTokens: 16000,
            json: true,
        );

        try {
            $draft = CurriculumDraft::fromAiJson($this->ai->complete($request)->json());
        } catch (AiException $e) {
            return $this->failed($grade, $subject, 'dbe_pdf', $fileName, $by, [$e->getMessage()]);
        }

        return $this->save($grade, $subject, $draft, 'dbe_pdf', $fileName, $by);
    }

    /**
     * Parses a CSV (term, title, weeks, caps_reference, summary, outcomes separated by "|").
     *
     * @throws ValidationException on an unreadable file
     */
    public function draftFromCsv(string $csv): CurriculumDraft
    {
        $draft = new CurriculumDraft;
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $header = array_map(fn ($h): string => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), escape: ''));
        foreach (['term', 'title'] as $required) {
            if (! in_array($required, $header, true)) {
                throw ValidationException::withMessages(['file' => "The CSV needs a “{$required}” column."]);
            }
        }
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, escape: '');
            $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));
            $draft->add(
                (int) $row['term'],
                (string) $row['title'],
                isset($row['weeks']) && $row['weeks'] !== '' ? (int) $row['weeks'] : null,
                isset($row['caps_reference']) && $row['caps_reference'] !== '' ? (string) $row['caps_reference'] : null,
                isset($row['summary']) && $row['summary'] !== '' ? (string) $row['summary'] : null,
                array_values(array_filter(array_map('trim', explode('|', (string) ($row['outcomes'] ?? ''))))),
            );
        }

        return $draft;
    }

    /** Saves a draft as a new version; it goes live straight away if the checks pass. */
    public function save(Grade $grade, Subject $subject, CurriculumDraft $draft, string $source, ?string $file, ?User $by): CurriculumVersion
    {
        $checks = $draft->check($this->terms($grade, $subject));

        return DB::transaction(function () use ($grade, $subject, $draft, $source, $file, $by, $checks): CurriculumVersion {
            $count = CurriculumVersion::query()->where('grade_id', $grade->id)->where('subject_id', $subject->id)->count();
            $version = CurriculumVersion::query()->create([
                'grade_id' => $grade->id,
                'subject_id' => $subject->id,
                'label' => 'Version '.($count + 1),
                'status' => $checks['errors'] === [] ? 'draft' : 'failed',
                'source' => $source,
                'source_file' => $file !== null ? mb_substr($file, 0, 191) : null,
                'checks' => $checks,
                'created_by_user_id' => $by?->id,
            ]);

            $sequence = [];
            foreach ($draft->topics as $t) {
                $sequence[$t['term']] = ($sequence[$t['term']] ?? 0) + 1;
                $topic = Topic::query()->create([
                    'grade_id' => $grade->id,
                    'subject_id' => $subject->id,
                    'curriculum_version_id' => $version->id,
                    'term' => $t['term'],
                    'sequence' => $sequence[$t['term']],
                    'weeks' => $t['weeks'],
                    'title' => $t['title'],
                    'summary' => $t['summary'],
                    'caps_reference' => $t['caps_reference'],
                    'status' => 'active',
                ]);
                foreach ($t['outcomes'] as $i => $statement) {
                    $topic->outcomes()->create(['statement' => $statement, 'sort' => $i]);
                }
            }

            if ($version->status === 'draft') {
                $this->activate($version, $by);
            }
            activity('curriculum')->performedOn($version)->causedBy($by)->withProperties(['grade' => $grade->code, 'subject' => $subject->code, 'source' => $source, 'topics' => $checks['topics'], 'errors' => count($checks['errors'])])
                ->event('version_created')->log('Curriculum version created');

            return $version->refresh();
        });
    }

    /** Makes a version the live one for its subject and grade; the previous one is retired. */
    public function activate(CurriculumVersion $version, ?User $by): void
    {
        if ($version->status === 'failed') {
            throw ValidationException::withMessages(['version' => 'This version did not pass the checks.']);
        }
        DB::transaction(function () use ($version, $by): void {
            CurriculumVersion::query()->where('grade_id', $version->grade_id)->where('subject_id', $version->subject_id)
                ->where('status', 'active')->whereKeyNot($version->id)->update(['status' => 'retired']);
            $version->forceFill(['status' => 'active', 'activated_at' => now()])->save();
            activity('curriculum')->performedOn($version)->causedBy($by)->event('version_activated')->log('Curriculum version activated');
        });
    }

    /**
     * Adds a prerequisite, refusing one that would make a loop.
     *
     * @throws ValidationException
     */
    public function addPrerequisite(Topic $topic, Topic $requires, string $strength = 'essential'): void
    {
        if ($topic->id === $requires->id || $this->reaches($requires->id, $topic->id)) {
            throw ValidationException::withMessages(['requires' => 'That would make a loop: the topics would each need the other first.']);
        }
        $topic->prerequisites()->syncWithoutDetaching([$requires->id => ['strength' => $strength]]);
    }

    private function reaches(int $from, int $target): bool
    {
        $seen = [];
        $queue = [$from];
        while ($queue !== []) {
            $id = array_shift($queue);
            if ($id === $target) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach (DB::table('topic_prerequisites')->where('topic_id', $id)->pluck('requires_topic_id') as $next) {
                $queue[] = (int) $next;
            }
        }

        return false;
    }

    private function terms(Grade $grade, Subject $subject): int
    {
        $pivot = DB::table('grade_subject')->where('grade_id', $grade->id)->where('subject_id', $subject->id)->value('terms');

        return max(1, (int) ($pivot ?? 4));
    }

    /** @param  list<string>  $errors */
    private function failed(Grade $grade, Subject $subject, string $source, string $file, ?User $by, array $errors): CurriculumVersion
    {
        $count = CurriculumVersion::query()->where('grade_id', $grade->id)->where('subject_id', $subject->id)->count();

        return CurriculumVersion::query()->create([
            'grade_id' => $grade->id, 'subject_id' => $subject->id, 'label' => 'Version '.($count + 1), 'status' => 'failed',
            'source' => $source, 'source_file' => mb_substr($file, 0, 191), 'created_by_user_id' => $by?->id,
            'checks' => ['errors' => $errors, 'warnings' => [], 'topics' => 0, 'terms' => [], 'weeks' => 0],
        ]);
    }
}
