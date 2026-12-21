<?php

declare(strict_types=1);

namespace App\Domain\Teachers;

use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Teacher onboarding and vetting (Sprint 16B, S16-5).
 *
 * A teacher fills in their profile and rate (inside HQ's range), uploads
 * four documents and links a short demo lesson, then submits. Documents are
 * encrypted at rest and only HQ staff with the vetting permission can open
 * them. HQ accepts or rejects each document, scores the demo, and approves,
 * asks for changes or rejects; the teacher is told each time. Nothing about
 * a teacher reaches learners until they are approved.
 */
final class TeacherOnboarding
{
    public const DOCUMENTS = [
        'id_document' => 'ID or passport',
        'qualification' => 'Highest teaching qualification',
        'sace' => 'SACE registration certificate',
        'police_clearance' => 'Police clearance (SAPS) not older than 6 months',
    ];

    public const LANGUAGES = ['en', 'zu', 'xh', 'af', 'st', 'tn', 'nso', 'ts', 'ss', 've', 'nr'];

    public const DEMO_CRITERIA = ['knowledge' => 'Subject knowledge', 'clarity' => 'Clear explanations', 'warmth' => 'Warm and safe with learners', 'language' => 'Language and pace for the grade'];

    public const EDITABLE = ['draft', 'changes_requested'];

    public const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly PlatformSettings $settings, private readonly Notifier $notifier) {}

    public function profile(User $user): TeacherProfile
    {
        return TeacherProfile::query()->firstOrCreate(['user_id' => $user->id], ['status' => 'draft', 'display_name' => $user->name]);
    }

    /** @return array{min: int, max: int} */
    public function rateRange(): array
    {
        return ['min' => $this->settings->int('teacher_rate_min'), 'max' => max($this->settings->int('teacher_rate_min'), $this->settings->int('teacher_rate_max'))];
    }

    /** @param  array<string, mixed>  $data */
    public function saveProfile(TeacherProfile $p, array $data): void
    {
        $range = $this->rateRange();
        $v = Validator::make($data, [
            'display_name' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:1200'],
            'subjects' => ['present', 'array', 'max:8'], 'subjects.*' => ['string', 'exists:subjects,code'],
            'grades' => ['present', 'array', 'max:14'], 'grades.*' => ['string', 'exists:grades,code'],
            'languages' => ['present', 'array', 'max:6'], 'languages.*' => [Rule::in(self::LANGUAGES)],
            'province' => ['nullable', Rule::in(array_keys((array) config('lumora.provinces')))],
            'hourly_rate' => ['nullable', 'integer', "min:{$range['min']}", "max:{$range['max']}"],
            'sace_number' => ['nullable', 'string', 'regex:/^[0-9]{5,12}$/'],
            'demo_url' => ['nullable', 'url:https', 'max:255'],
            'demo_notes' => ['nullable', 'string', 'max:500'],
        ], ['sace_number.regex' => 'Enter your SACE registration number (numbers only).', 'hourly_rate.min' => "Your rate must be between R{$range['min']} and R{$range['max']} an hour.", 'hourly_rate.max' => "Your rate must be between R{$range['min']} and R{$range['max']} an hour."])->validate();
        $locked = ! in_array($p->status, self::EDITABLE, true);
        // Once submitted, only the bio, languages and rate can change; the rest is what HQ checked.
        $fields = $locked ? ['bio', 'languages', 'hourly_rate'] : ['display_name', 'bio', 'subjects', 'grades', 'languages', 'province', 'hourly_rate', 'sace_number', 'demo_url', 'demo_notes'];
        $p->forceFill(array_intersect_key(array_map(fn ($x) => is_array($x) ? array_values(array_unique($x)) : $x, $v), array_flip($fields)))->save();
        activity('teachers')->causedBy($p->user)->performedOn($p)->event('teacher_profile_saved')->log('Teacher profile saved');
    }

    public function upload(TeacherProfile $p, string $kind, UploadedFile $file): TeacherDocument
    {
        if (! array_key_exists($kind, self::DOCUMENTS)) {
            abort(404);
        }
        if (! in_array($p->status, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['file' => 'Your application is with Lumora. You can change documents if we ask for changes.']);
        }
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(self::MAX_BYTES / 1024)]])->validate();
        $path = "teachers/{$p->id}/{$kind}-".Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())));
        $old = TeacherDocument::query()->where('teacher_profile_id', $p->id)->where('kind', $kind)->first();
        if ($old !== null) {
            Storage::disk('local')->delete($old->path);
            $old->delete();
        }
        $doc = TeacherDocument::query()->create(['teacher_profile_id' => $p->id, 'kind' => $kind, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 191),
            'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(), 'status' => 'pending']);
        activity('teachers')->causedBy($p->user)->performedOn($p)->withProperties(['kind' => $kind])->event('teacher_document_uploaded')->log('Teacher document uploaded');

        return $doc;
    }

    /** @return list<string> what is still missing before the teacher can submit */
    public function missing(TeacherProfile $p): array
    {
        $missing = [];
        foreach (['display_name' => 'Your name', 'bio' => 'About you', 'province' => 'Province', 'hourly_rate' => 'Hourly rate', 'sace_number' => 'SACE number', 'demo_url' => 'Demo lesson link'] as $k => $label) {
            if (blank($p->getAttribute($k))) {
                $missing[] = $label;
            }
        }
        foreach (['subjects' => 'Subjects', 'grades' => 'Grades', 'languages' => 'Languages'] as $k => $label) {
            if (($p->getAttribute($k) ?? []) === []) {
                $missing[] = $label;
            }
        }
        $have = TeacherDocument::query()->where('teacher_profile_id', $p->id)->where('status', '!=', 'rejected')->pluck('kind')->all();
        foreach (self::DOCUMENTS as $k => $label) {
            if (! in_array($k, $have, true)) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    public function submit(TeacherProfile $p): void
    {
        if (! in_array($p->status, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['status' => 'Your application has already been sent.']);
        }
        if (($missing = $this->missing($p)) !== []) {
            throw ValidationException::withMessages(['status' => 'Still needed: '.implode(', ', $missing).'.']);
        }
        $p->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
        activity('teachers')->causedBy($p->user)->performedOn($p)->event('teacher_submitted')->log('Teacher application submitted');
        $this->notifier->send($p->user, 'teacher_application', ['title' => 'Application received', 'body' => 'Thank you. The Lumora team will check your documents and demo lesson and let you know, usually within 5 working days.', 'url' => '/teach']);
    }

    public function reviewDocument(TeacherDocument $doc, string $status, ?string $note, User $by): void
    {
        $doc->forceFill(['status' => $status, 'note' => $note, 'reviewed_by_user_id' => $by->id, 'reviewed_at' => now()])->save();
        activity('teachers')->causedBy($by)->withProperties(['document' => $doc->id, 'kind' => $doc->kind, 'status' => $status])->event('teacher_document_reviewed')->log('Teacher document reviewed');
    }

    /** @param  array<string, int>  $scores */
    public function scoreDemo(TeacherProfile $p, array $scores, ?string $note, User $by): void
    {
        $clean = [];
        foreach (array_keys(self::DEMO_CRITERIA) as $k) {
            $score = (int) ($scores[$k] ?? 0);
            if ($score < 1 || $score > 5) {
                throw ValidationException::withMessages(["scores.{$k}" => 'Score each part from 1 to 5.']);
            }
            $clean[$k] = $score;
        }
        $p->forceFill(['demo_scores' => $clean, 'demo_review_note' => $note])->save();
        activity('teachers')->causedBy($by)->performedOn($p)->withProperties(['scores' => $clean])->event('teacher_demo_scored')->log('Teacher demo lesson scored');
    }

    /** approve | changes | reject | suspend */
    public function decide(TeacherProfile $p, string $decision, ?string $note, User $by): void
    {
        if ($decision === 'approve') {
            $docs = TeacherDocument::query()->where('teacher_profile_id', $p->id)->pluck('status', 'kind');
            $unaccepted = array_filter(array_keys(self::DOCUMENTS), fn (string $k): bool => ($docs[$k] ?? null) !== 'accepted');
            if ($unaccepted !== []) {
                throw ValidationException::withMessages(['decision' => 'Accept every document first.']);
            }
            $scores = $p->demo_scores ?? [];
            if (count($scores) < count(self::DEMO_CRITERIA) || min($scores) < 3) {
                throw ValidationException::withMessages(['decision' => 'Score the demo lesson first. Every part needs at least 3 to approve.']);
            }
        }
        if (in_array($decision, ['changes', 'reject'], true) && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the teacher what to change, or why.']);
        }
        $status = ['approve' => 'approved', 'changes' => 'changes_requested', 'reject' => 'rejected', 'suspend' => 'suspended'][$decision];
        DB::transaction(function () use ($p, $status, $note, $by): void {
            $p->forceFill(['status' => $status, 'decided_at' => now(), 'decided_by_user_id' => $by->id, 'decision_note' => $note])->save();
            if ($status === 'approved') {
                $p->user->assignRole('teacher');
            }
        });
        activity('teachers')->causedBy($by)->performedOn($p)->withProperties(['status' => $status])->event('teacher_decided')->log('Teacher application decided');
        [$title, $body] = match ($status) {
            'approved' => ['You’re approved to teach on Lumora', 'Welcome! Your profile is ready. Bookings open when Ask a Teacher launches.'],
            'changes_requested' => ['Changes needed on your application', (string) $note],
            'rejected' => ['Your application to teach on Lumora', (string) $note],
            default => ['Your teaching on Lumora is paused', $note ?: 'Please contact Lumora support.'],
        };
        $this->notifier->send($p->user, 'teacher_application', ['title' => $title, 'body' => $body, 'url' => '/teach']);
    }

    /** Decrypted bytes for HQ viewing. */
    public function contents(TeacherDocument $doc): string
    {
        return Crypt::decryptString((string) Storage::disk('local')->get($doc->path));
    }

    /** @return array<string, mixed> */
    public function view(TeacherProfile $p, bool $forStaff = false): array
    {
        $docs = TeacherDocument::query()->where('teacher_profile_id', $p->id)->get()->keyBy('kind');
        $subjects = Subject::query()->whereIn('code', $p->subjects ?? [])->pluck('name', 'code');
        $grades = Grade::query()->whereIn('code', $p->grades ?? [])->pluck('name', 'code');

        return [
            'id' => $p->id, 'status' => $p->status, 'display_name' => $p->display_name, 'bio' => $p->bio, 'subjects' => $p->subjects ?? [], 'grades' => $p->grades ?? [], 'languages' => $p->languages ?? [],
            'subject_names' => array_values(array_map('strval', array_intersect_key($subjects->all(), array_flip($p->subjects ?? [])))), 'grade_names' => array_values(array_map('strval', $grades->all())),
            'province' => $p->province, 'hourly_rate' => $p->hourly_rate, 'sace_number' => $p->sace_number, 'demo_url' => $p->demo_url, 'demo_notes' => $p->demo_notes,
            'submitted_at' => $p->submitted_at?->toDateString(), 'decided_at' => $p->decided_at?->toDateString(), 'decision_note' => $p->decision_note,
            'documents' => array_map(fn (string $k, string $label): array => ['kind' => $k, 'label' => $label] + ($docs->has($k) ? [
                'uploaded' => true, 'id' => $docs[$k]->id, 'name' => $docs[$k]->original_name, 'size' => $docs[$k]->size, 'status' => $docs[$k]->status, 'note' => $docs[$k]->note,
            ] : ['uploaded' => false, 'status' => null]), array_keys(self::DOCUMENTS), self::DOCUMENTS),
            'missing' => $this->missing($p),
        ] + ($forStaff ? ['demo_scores' => $p->demo_scores, 'demo_review_note' => $p->demo_review_note, 'user' => ['name' => $p->user->name, 'email' => $p->user->email, 'phone' => $p->user->phone, 'joined' => $p->user->created_at?->toDateString()]] : []);
    }
}
