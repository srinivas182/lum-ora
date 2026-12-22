<?php

declare(strict_types=1);

namespace App\Domain\Teachers;

use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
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

    /** Sprint 20A: mentors (S20-2) give proof of their work or study instead of teaching papers. */
    public const MENTOR_DOCUMENTS = [
        'id_document' => 'ID or passport',
        'police_clearance' => 'Police clearance (SAPS) not older than 6 months',
        'experience' => 'Proof of your work or study (CV, LinkedIn PDF or a letter)',
    ];

    /** Sprint 20A: HQ scores a short intro call with each mentor. */
    public const INTRO_CRITERIA = ['safe' => 'Safe and warm with young people', 'experience' => 'Relevant experience', 'communication' => 'Clear communication'];

    public const EDITABLE = ['draft', 'changes_requested'];

    public const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly PlatformSettings $settings, private readonly Notifier $notifier) {}

    public function profile(User $user): TeacherProfile
    {
        return TeacherProfile::query()->firstOrCreate(['user_id' => $user->id], ['status' => 'draft', 'display_name' => $user->name, 'kind' => $user->hasRole('mentor') ? 'mentor' : 'teacher']);
    }

    /** @return array<string, string> the documents this person must upload */
    public static function documents(TeacherProfile $p): array
    {
        return $p->kind === 'mentor' ? self::MENTOR_DOCUMENTS : self::DOCUMENTS;
    }

    /** @return array<string, string> what HQ scores: the demo lesson (teachers) or the intro call (mentors) */
    public static function criteria(TeacherProfile $p): array
    {
        return $p->kind === 'mentor' ? self::INTRO_CRITERIA : self::DEMO_CRITERIA;
    }

    /** @return array{min: int, max: int} */
    public function rateRange(): array
    {
        return ['min' => $this->settings->int('teacher_rate_min'), 'max' => max($this->settings->int('teacher_rate_min'), $this->settings->int('teacher_rate_max'))];
    }

    /** @param  array<string, mixed>  $data */
    public function saveProfile(TeacherProfile $p, array $data): void
    {
        if ($p->kind === 'mentor') {
            $this->saveMentor($p, $data);

            return;
        }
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

    /**
     * Sprint 20A: a mentor's profile (S20-1). A volunteer has no rate; otherwise the rate sits inside HQ's range.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveMentor(TeacherProfile $p, array $data): void
    {
        $range = $this->rateRange();
        $volunteer = filter_var($data['volunteer'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $v = Validator::make($data, [
            'display_name' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:1200'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:120'],
            'areas' => ['present', 'array', 'max:4'], 'areas.*' => ['string', 'exists:strength_areas,key'],
            'careers' => ['present', 'array', 'max:6'], 'careers.*' => ['string', Rule::exists('careers', 'slug')->where('status', 'published')],
            'languages' => ['present', 'array', 'max:6'], 'languages.*' => [Rule::in(self::LANGUAGES)],
            'province' => ['nullable', Rule::in(array_keys((array) config('lumora.provinces')))],
            'volunteer' => ['boolean'],
            'hourly_rate' => $volunteer ? ['nullable'] : ['nullable', 'integer', "min:{$range['min']}", "max:{$range['max']}"],
        ], ['hourly_rate.min' => "Your rate must be between R{$range['min']} and R{$range['max']} an hour, or choose to volunteer.", 'hourly_rate.max' => "Your rate must be between R{$range['min']} and R{$range['max']} an hour, or choose to volunteer."])->validate();
        $v['volunteer'] = $volunteer;
        if ($volunteer) {
            $v['hourly_rate'] = null;
        }
        $locked = ! in_array($p->status, self::EDITABLE, true);
        // Once submitted, only the story, languages, careers, rate and volunteering can change; the rest is what HQ checked.
        $fields = $locked ? ['bio', 'languages', 'careers', 'hourly_rate', 'volunteer'] : ['display_name', 'bio', 'job_title', 'organisation', 'areas', 'careers', 'languages', 'province', 'hourly_rate', 'volunteer'];
        $p->forceFill(array_intersect_key(array_map(fn ($x) => is_array($x) ? array_values(array_unique($x)) : $x, $v), array_flip($fields)))->save();
        activity('teachers')->causedBy($p->user)->performedOn($p)->event('mentor_profile_saved')->log('Mentor profile saved');
    }

    public function upload(TeacherProfile $p, string $kind, UploadedFile $file): TeacherDocument
    {
        if (! array_key_exists($kind, self::documents($p))) {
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
        if ($p->kind === 'mentor') {
            foreach (['display_name' => 'Your name', 'bio' => 'Your story', 'job_title' => 'What you do', 'province' => 'Province'] as $k => $label) {
                if (blank($p->getAttribute($k))) {
                    $missing[] = $label;
                }
            }
            if (! $p->volunteer && blank($p->hourly_rate)) {
                $missing[] = 'Hourly rate, or volunteer';
            }
            foreach (['areas' => 'Strength areas', 'languages' => 'Languages'] as $k => $label) {
                if (($p->getAttribute($k) ?? []) === []) {
                    $missing[] = $label;
                }
            }
        } else {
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
        }
        $have = TeacherDocument::query()->where('teacher_profile_id', $p->id)->where('status', '!=', 'rejected')->pluck('kind')->all();
        foreach (self::documents($p) as $k => $label) {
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
        $body = $p->kind === 'mentor' ? 'Thank you. The Lumora team will check your documents and set up a short intro call, usually within 5 working days.' : 'Thank you. The Lumora team will check your documents and demo lesson and let you know, usually within 5 working days.';
        $this->notifier->send($p->user, 'teacher_application', ['title' => 'Application received', 'body' => $body, 'url' => '/teach']);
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
        foreach (array_keys(self::criteria($p)) as $k) {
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
            $unaccepted = array_filter(array_keys(self::documents($p)), fn (string $k): bool => ($docs[$k] ?? null) !== 'accepted');
            if ($unaccepted !== []) {
                throw ValidationException::withMessages(['decision' => 'Accept every document first.']);
            }
            $scores = $p->demo_scores ?? [];
            if (count($scores) < count(self::criteria($p)) || min($scores) < 3) {
                throw ValidationException::withMessages(['decision' => ($p->kind === 'mentor' ? 'Score the intro call first.' : 'Score the demo lesson first.').' Every part needs at least 3 to approve.']);
            }
        }
        if (in_array($decision, ['changes', 'reject'], true) && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the '.$p->kind.' what to change, or why.']);
        }
        $status = ['approve' => 'approved', 'changes' => 'changes_requested', 'reject' => 'rejected', 'suspend' => 'suspended'][$decision];
        DB::transaction(function () use ($p, $status, $note, $by): void {
            $p->forceFill(['status' => $status, 'decided_at' => now(), 'decided_by_user_id' => $by->id, 'decision_note' => $note])->save();
            if ($status === 'approved') {
                $p->user->assignRole($p->kind === 'mentor' ? 'mentor' : 'teacher');
            }
        });
        activity('teachers')->causedBy($by)->performedOn($p)->withProperties(['status' => $status])->event('teacher_decided')->log('Teacher application decided');
        $mentor = $p->kind === 'mentor';
        [$title, $body] = match ($status) {
            'approved' => $mentor ? ['You’re approved to mentor on Lumora', 'Welcome! Learners aged 13–18 can now find you and ask for a session. Set your free times in the mentor portal.'] : ['You’re approved to teach on Lumora', 'Welcome! Your profile is ready. Bookings open when Ask a Teacher launches.'],
            'changes_requested' => ['Changes needed on your application', (string) $note],
            'rejected' => [$mentor ? 'Your application to mentor on Lumora' : 'Your application to teach on Lumora', (string) $note],
            default => [$mentor ? 'Your mentoring on Lumora is paused' : 'Your teaching on Lumora is paused', $note ?: 'Please contact Lumora support.'],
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
            'id' => $p->id, 'kind' => $p->kind, 'status' => $p->status,
            'job_title' => $p->job_title, 'organisation' => $p->organisation, 'areas' => $p->areas ?? [], 'careers' => $p->careers ?? [], 'volunteer' => $p->volunteer,
            'career_names' => $p->careers ? array_values(Career::query()->whereIn('slug', $p->careers)->pluck('title')->map(fn ($t): string => (string) $t)->all()) : [],
            'criteria' => self::criteria($p), 'display_name' => $p->display_name, 'bio' => $p->bio, 'subjects' => $p->subjects ?? [], 'grades' => $p->grades ?? [], 'languages' => $p->languages ?? [],
            'subject_names' => array_values(array_map('strval', array_intersect_key($subjects->all(), array_flip($p->subjects ?? [])))), 'grade_names' => array_values(array_map('strval', $grades->all())),
            'province' => $p->province, 'hourly_rate' => $p->hourly_rate, 'sace_number' => $p->sace_number, 'demo_url' => $p->demo_url, 'demo_notes' => $p->demo_notes,
            'submitted_at' => $p->submitted_at?->toDateString(), 'decided_at' => $p->decided_at?->toDateString(), 'decision_note' => $p->decision_note,
            'documents' => array_map(fn (string $k, string $label): array => ['kind' => $k, 'label' => $label] + ($docs->has($k) ? [
                'uploaded' => true, 'id' => $docs[$k]->id, 'name' => $docs[$k]->original_name, 'size' => $docs[$k]->size, 'status' => $docs[$k]->status, 'note' => $docs[$k]->note,
            ] : ['uploaded' => false, 'status' => null]), array_keys(self::documents($p)), self::documents($p)),
            'missing' => $this->missing($p),
        ] + ($forStaff ? ['demo_scores' => $p->demo_scores, 'demo_review_note' => $p->demo_review_note, 'user' => ['name' => $p->user->name, 'email' => $p->user->email, 'phone' => $p->user->phone, 'joined' => $p->user->created_at?->toDateString()]] : []);
    }
}
