<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Domain\Speech\SpeechToText;
use App\Jobs\CheckMakeEvidence;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ChallengeEvidence;
use App\Models\LearnerProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Make & show (Sprint 10B, spec §4.2; S10-3, S10-4).
 *
 * - Upload: photos (re-encoded to JPEG ≤ 1600 px, which removes EXIF and
 *   location), videos up to 30 s and 20 MB, voice notes up to 60 s, all on
 *   private storage.
 * - Checks, all automatic: type, size and real duration (ffprobe) → for
 *   photos and a video frame, a vision model (matches the brief, safe, no
 *   faces, no personal details) → for voice, transcription and moderation.
 *   Evidence that fails, or cannot be checked, is never shown to anyone but
 *   the learner, with a kind reason.
 * - Test: enough passed evidence of the allowed kinds, and a reflection that
 *   is long enough and passes moderation.
 */
class MakeAndShow
{
    public const LIMITS = ['photo' => ['max' => 3, 'kb' => 10240], 'video' => ['max' => 1, 'kb' => 20480, 'seconds' => 30], 'voice' => ['max' => 1, 'kb' => 6144, 'seconds' => 60]];

    public const MIMES = [
        'photo' => ['image/jpeg', 'image/png', 'image/webp'],
        'video' => ['video/mp4', 'video/quicktime', 'video/webm', 'video/3gpp'],
        'voice' => ['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/webm', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/3gpp', 'video/webm', 'video/mp4'],
    ];

    /** Kind reasons, by the first thing that failed (never the model's own words). */
    public const REASONS = [
        'unavailable' => ['en' => 'We can’t check this kind of file right now. Please try a photo instead.', 'zu' => 'Asikwazi ukuhlola lolu hlobo lwefayela okwamanje. Sicela uzame isithombe.'],
        'later' => ['en' => 'We can’t check photos right now. Please try again a little later.', 'zu' => 'Asikwazi ukuhlola izithombe okwamanje. Sicela uzame futhi emva kwesikhashana.'],
        'faces' => ['en' => 'Please show your make without people’s faces in the picture.', 'zu' => 'Sicela ubonise into oyenzile ngaphandle kobuso babantu esithombeni.'],
        'personal' => ['en' => 'Please leave out names, addresses or school badges.', 'zu' => 'Sicela ushiye ngaphandle amagama, amakheli noma izimpawu zesikole.'],
        'unsafe' => ['en' => 'This can’t be shared. Please try again with a picture of your make.', 'zu' => 'Lokhu akukwazi ukwabelwana. Sicela uzame futhi ngesithombe sento oyenzile.'],
        'mismatch' => ['en' => 'We couldn’t see your make clearly. Try again with a clear picture of what you made.', 'zu' => 'Asikwazanga ukubona kahle into oyenzile. Zama futhi ngesithombe esicacile.'],
        'long' => ['en' => 'That is longer than allowed. Please keep it short.', 'zu' => 'Lokho kude kakhulu kunokuvunyelwe. Sicela ukwenze kube kufushane.'],
        'empty' => ['en' => 'We couldn’t hear anything. Please record again, close to the phone.', 'zu' => 'Asizwanga lutho. Sicela uqophe futhi, eduze nefoni.'],
    ];

    public function __construct(
        private readonly AiGateway $ai,
        private readonly Moderation $moderation,
        private readonly SpeechToText $speech,
        private readonly MediaTools $media,
    ) {}

    public function upload(ChallengeAttempt $attempt, LearnerProfile $learner, string $kind, UploadedFile $file): ChallengeEvidence
    {
        $limits = self::LIMITS[$kind] ?? throw ValidationException::withMessages(['kind' => 'Unknown kind of evidence.']);
        $allowed = (array) (($attempt->challenge->scene['evidence']['kinds'] ?? null) ?: ['photo']);
        if (! in_array($kind, $allowed, true)) {
            throw ValidationException::withMessages(['kind' => 'This make does not take that kind of evidence.']);
        }
        if (ChallengeEvidence::query()->where('challenge_attempt_id', $attempt->id)->where('kind', $kind)->count() >= $limits['max']) {
            throw ValidationException::withMessages(['file' => "You can share at most {$limits['max']} of these. Remove one first."]);
        }
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::MIMES[$kind], true) || $file->getSize() > $limits['kb'] * 1024) {
            throw ValidationException::withMessages(['file' => 'That file type or size is not allowed.']);
        }

        $uuid = (string) Str::uuid();
        $dir = "evidence/{$learner->uuid}";
        if ($kind === 'photo') {
            $bytes = $this->reencode((string) file_get_contents($file->getRealPath()));
            $path = "{$dir}/{$uuid}.jpg";
            Storage::disk('local')->put($path, $bytes);
            $mime = 'image/jpeg';
            $size = strlen($bytes);
        } else {
            $ext = $kind === 'video' ? 'mp4' : 'audio';
            $path = "{$dir}/{$uuid}.{$ext}";
            Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));
            $size = (int) $file->getSize();
        }
        $evidence = ChallengeEvidence::query()->create(['challenge_attempt_id' => $attempt->id, 'learner_profile_id' => $learner->id, 'kind' => $kind, 'path' => $path, 'mime' => $mime, 'bytes' => $size, 'status' => 'checking']);
        $evidence->forceFill(['uuid' => $uuid])->save();
        CheckMakeEvidence::dispatch($evidence->id);

        return $evidence->refresh();
    }

    /** Runs the automatic checks. Safe to run again. */
    public function check(ChallengeEvidence $evidence): void
    {
        $challenge = $evidence->attempt->challenge;
        $file = Storage::disk('local')->path($evidence->path);
        try {
            match ($evidence->kind) {
                'photo' => $this->vision($evidence, $challenge, (string) file_get_contents($file)),
                'video' => $this->video($evidence, $challenge, $file),
                'voice' => $this->voice($evidence, $file),
                default => $this->fail($evidence, 'unavailable', []),
            };
        } catch (Throwable $e) {
            report($e);
            $this->fail($evidence, 'unavailable', ['error' => 'check failed']);
        }
    }

    public function remove(ChallengeEvidence $evidence): void
    {
        Storage::disk('local')->delete(array_filter([$evidence->path, $evidence->poster_path]));
        $evidence->delete();
    }

    /**
     * The make's test: passed evidence the learner picked, and a reflection.
     *
     * @param  array<array-key, mixed>  $design  {evidence: [uuid], reflection: string}
     * @return array{passed: bool, checks: list<array{key: string, passed: bool, message: string, params: array<string, int|string>}>, stats: array<string, mixed>}
     */
    public function evaluate(Challenge $challenge, ChallengeAttempt $attempt, array $design): array
    {
        $picked = array_values(array_filter((array) ($design['evidence'] ?? []), 'is_string'));
        $kinds = (array) (($challenge->scene['evidence']['kinds'] ?? null) ?: ['photo']);
        $passed = ChallengeEvidence::query()->where('challenge_attempt_id', $attempt->id)->whereIn('uuid', $picked)->where('status', 'passed')->whereIn('kind', $kinds)->get();
        $reflection = trim((string) ($design['reflection'] ?? ''));
        $words = $reflection === '' ? 0 : count(preg_split('/\s+/u', $reflection) ?: []);
        $checks = [];
        foreach ($challenge->tests as $t) {
            if (($t['key'] ?? '') === 'evidence') {
                $min = (int) ($t['min'] ?? 1);
                $checks[] = $passed->count() >= $min
                    ? ['key' => 'evidence', 'passed' => true, 'message' => 'workbench.make.evidence', 'params' => ['n' => $passed->count()]]
                    : ['key' => 'evidence', 'passed' => false, 'message' => 'workbench.make.evidence.few', 'params' => ['n' => $passed->count(), 'min' => $min]];
            }
            if (($t['key'] ?? '') === 'reflection') {
                $min = (int) ($t['min_words'] ?? 5);
                if ($words < $min) {
                    $checks[] = ['key' => 'reflection', 'passed' => false, 'message' => 'workbench.make.reflection.short', 'params' => ['min' => $min]];
                } elseif (! $this->moderation->check($reflection)['pass']) {
                    $checks[] = ['key' => 'reflection', 'passed' => false, 'message' => 'workbench.make.reflection.unkind', 'params' => []];
                } else {
                    $checks[] = ['key' => 'reflection', 'passed' => true, 'message' => 'workbench.make.reflection', 'params' => []];
                }
            }
        }
        $ok = $checks !== [];
        foreach ($checks as $c) {
            $ok = $ok && $c['passed'];
        }

        return ['passed' => $ok, 'checks' => $checks, 'stats' => ['evidence' => $passed->pluck('uuid')->all(), 'reflection' => mb_substr($reflection, 0, 600)]];
    }

    private function video(ChallengeEvidence $evidence, Challenge $challenge, string $file): void
    {
        if (! $this->media->available()) {
            $this->fail($evidence, 'unavailable', ['media' => 'missing']);

            return;
        }
        $probe = $this->media->probe($file);
        if (! $probe['video'] || $probe['duration'] === null) {
            $this->fail($evidence, 'unavailable', ['probe' => $probe]);

            return;
        }
        $evidence->forceFill(['duration' => $probe['duration']])->save();
        if ($probe['duration'] > self::LIMITS['video']['seconds'] + 1) {
            $this->fail($evidence, 'long', ['probe' => $probe]);

            return;
        }
        $frame = $this->media->frame($file, min(1.0, $probe['duration'] / 2));
        if ($frame === null) {
            $this->fail($evidence, 'unavailable', ['frame' => 'none']);

            return;
        }
        $poster = preg_replace('/\.mp4$/', '.jpg', $evidence->path) ?? $evidence->path.'.jpg';
        Storage::disk('local')->put($poster, $frame);
        $evidence->forceFill(['poster_path' => $poster])->save();
        $this->vision($evidence, $challenge, $frame);
    }

    private function voice(ChallengeEvidence $evidence, string $file): void
    {
        if (! $this->media->available() || ! $this->speech->available()) {
            $this->fail($evidence, 'unavailable', ['speech' => 'missing']);

            return;
        }
        $probe = $this->media->probe($file);
        $evidence->forceFill(['duration' => $probe['duration']])->save();
        if (! $probe['audio'] || $probe['duration'] === null) {
            $this->fail($evidence, 'unavailable', ['probe' => $probe]);

            return;
        }
        if ($probe['duration'] > self::LIMITS['voice']['seconds'] + 1) {
            $this->fail($evidence, 'long', ['probe' => $probe]);

            return;
        }
        $wav = $this->media->wav($file);
        $language = LearnerProfile::query()->whereKey($evidence->learner_profile_id)->value('home_language') === 'zu' ? 'zu' : 'en';
        $text = $wav === null ? '' : trim($this->speech->transcribe($wav, 'wav', $language));
        if ($text === '') {
            $this->fail($evidence, 'empty', []);

            return;
        }
        $moderation = $this->moderation->check($text);
        if (! $moderation['pass']) {
            $this->fail($evidence, 'unsafe', ['moderation' => $moderation]);

            return;
        }
        $evidence->forceFill(['status' => 'passed', 'transcript' => mb_substr($text, 0, 2000), 'reason' => null, 'checks' => ['moderation' => $moderation]])->save();
    }

    private function vision(ChallengeEvidence $evidence, Challenge $challenge, string $jpeg): void
    {
        if (! $this->ai->available()) {
            $this->fail($evidence, 'later', ['ai' => 'missing']);

            return;
        }
        $brief = ($challenge->title['en'] ?? '').': '.($challenge->scene['make']['en'] ?? $challenge->brief['en'] ?? '');
        $r = $this->ai->complete(new AiRequest('content_review',
            'You check photos that children (ages 8–18) in South Africa share of things they made at home, for a private learning portfolio. '
            .'Reply only with JSON: {"matches_brief": bool, "safe": bool, "faces": bool, "personal_info": bool}. '
            .'"matches_brief": the picture plausibly shows a home-made attempt at the task (be generous: rough, unfinished or simple attempts count). '
            .'"safe": nothing violent, sexual, dangerous, hateful or upsetting. "faces": any clearly visible human face. "personal_info": readable names, addresses, phone numbers, school badges or ID documents.',
            [['role' => 'user', 'content' => "The task was: {$brief}"]],
            [['mime' => 'image/jpeg', 'data' => base64_encode($jpeg)]], maxTokens: 200, json: true));
        $j = $r->json();
        $reason = match (true) {
            ($j['safe'] ?? false) !== true => 'unsafe',
            ($j['faces'] ?? true) !== false => 'faces',
            ($j['personal_info'] ?? true) !== false => 'personal',
            ($j['matches_brief'] ?? false) !== true => 'mismatch',
            default => null,
        };
        $checks = ['vision' => $j, 'model' => $r->model];
        if ($reason !== null) {
            $this->fail($evidence, $reason, $checks);

            return;
        }
        $evidence->forceFill(['status' => 'passed', 'reason' => null, 'checks' => $checks])->save();
    }

    /** @param  array<string, mixed>  $checks */
    private function fail(ChallengeEvidence $evidence, string $why, array $checks): void
    {
        $evidence->forceFill(['status' => 'failed', 'reason' => self::REASONS[$why], 'checks' => $checks + ['why' => $why]])->save();
    }

    /** Re-encodes any photo to a plain JPEG (≤ 1600 px): drops EXIF, GPS and anything hidden in the file. */
    private function reencode(string $bytes): string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw ValidationException::withMessages(['file' => 'That photo could not be read. Please try another.']);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 1600 / max($w, $h));
        if ($scale < 1) {
            $resized = imagescale($img, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            if ($resized !== false) {
                $img = $resized;
            }
        }
        ob_start();
        imagejpeg($img, null, 82);

        return (string) ob_get_clean();
    }
}
