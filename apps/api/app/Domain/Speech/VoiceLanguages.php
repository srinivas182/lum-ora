<?php

declare(strict_types=1);

namespace App\Domain\Speech;

use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Voice in more languages (Sprint 24A, S24-1..3). English and isiZulu are
 * always live. Other languages move Off → Testing → Live, and go live only
 * when a reviewer has ticked every QA check. In Testing a language is offered
 * only to learners HQ names as testers.
 */
final class VoiceLanguages
{
    public const BUILT_IN = ['en' => 'English', 'zu' => 'isiZulu'];

    public const NAMES = ['xh' => 'isiXhosa', 'af' => 'Afrikaans', 'st' => 'Sesotho'];

    public const STAGES = ['off', 'testing', 'live'];

    public const CHECKS = [
        'read_aloud' => 'Read-aloud samples sound right',
        'voice_input' => 'Voice questions are understood',
        'lum_reply' => 'Lum’s replies read naturally',
        'glossary' => 'Glossary of school terms checked',
    ];

    /** Sample phrases reviewers hear and judge (S24-4); reviewers flag anything wrong. */
    public const SAMPLES = [
        'xh' => ['Molo! Ndingu-Lumi. Masifunde kunye namhlanje.', 'Lo mbuzo ufuna ukuba ufumane impendulo ngokudibanisa amanani.', 'Wenze kakuhle! Masiqhubeke kwinyathelo elilandelayo.'],
        'af' => ['Hallo! Ek is Lumi. Kom ons leer vandag saam.', 'Hierdie vraag vra jou om die getalle bymekaar te tel.', 'Mooi so! Kom ons gaan aan na die volgende stap.'],
        'st' => ['Dumela! Ke nna Lumi. A re ithuteng mmoho kajeno.', 'Potso ena e o kopa ho kopanya dipalo.', 'O entse hantle! A re tswelleng mohatong o latelang.'],
        'zu' => ['Sawubona! NginguLumi. Masifunde ndawonye namuhla.'],
        'en' => ['Hello! I am Lumi. Let’s learn together today.'],
    ];

    public static function name(string $code): string
    {
        return self::BUILT_IN[$code] ?? self::NAMES[$code] ?? $code;
    }

    public function stage(string $code): string
    {
        if (isset(self::BUILT_IN[$code])) {
            return 'live';
        }

        return (string) (DB::table('voice_languages')->where('language', $code)->value('stage') ?? 'off');
    }

    /** @return list<array{code: string, name: string, stage: string}> Languages this learner may choose. */
    public function optionsFor(LearnerProfile $learner): array
    {
        $tester = DB::table('voice_language_testers')->where('learner_profile_id', $learner->id)->pluck('language')->all();
        $out = [];
        foreach (self::BUILT_IN as $code => $name) {
            $out[] = ['code' => $code, 'name' => $name, 'stage' => 'live'];
        }
        foreach (DB::table('voice_languages')->whereIn('stage', ['testing', 'live'])->orderBy('language')->get() as $row) {
            if ($row->stage === 'live' || in_array($row->language, $tester, true)) {
                $out[] = ['code' => (string) $row->language, 'name' => self::name((string) $row->language), 'stage' => (string) $row->stage];
            }
        }

        return $out;
    }

    public function allowed(LearnerProfile $learner, string $code): bool
    {
        return in_array($code, array_column($this->optionsFor($learner), 'code'), true);
    }

    /** The language Lum hears and speaks for this learner (S24-3). */
    public function resolve(LearnerProfile $learner): string
    {
        foreach ([$learner->voice_language, $learner->home_language] as $code) {
            if (is_string($code) && $code !== '' && $this->allowed($learner, $code)) {
                return $code;
            }
        }

        return 'en';
    }

    public function choose(LearnerProfile $learner, ?string $code): void
    {
        if ($code !== null && ! $this->allowed($learner, $code)) {
            throw ValidationException::withMessages(['language' => 'That voice language isn’t available yet.']);
        }
        $learner->forceFill(['voice_language' => $code])->save();
    }

    /** @param  bool  $passed  ticked or unticked by the reviewer */
    public function tick(string $code, string $check, bool $passed, User $by): void
    {
        abort_unless(isset(self::NAMES[$code]) && isset(self::CHECKS[$check]), 404);
        $row = DB::table('voice_languages')->where('language', $code)->first();
        $checks = json_decode((string) ($row->checks ?? '{}'), true) ?: [];
        if ($passed) {
            $checks[$check] = ['by' => $by->name, 'at' => now()->toIso8601String()];
        } else {
            unset($checks[$check]);
        }
        $update = ['checks' => json_encode($checks), 'updated_at' => now()];
        // A failed check takes a live language back to testing.
        if (! $passed && ($row->stage ?? 'off') === 'live') {
            $update += ['stage' => 'testing', 'live_at' => null, 'live_by' => null];
        }
        DB::table('voice_languages')->where('language', $code)->update($update);
        activity('languages')->causedBy($by)->withProperties(['language' => $code, 'check' => $check, 'passed' => $passed])->event('voice_check')->log('Voice language check '.($passed ? 'ticked' : 'cleared'));
    }

    public function setStage(string $code, string $stage, User $by, ?string $notes = null): void
    {
        abort_unless(isset(self::NAMES[$code]) && in_array($stage, self::STAGES, true), 404);
        $row = DB::table('voice_languages')->where('language', $code)->first();
        $checks = json_decode((string) ($row->checks ?? '{}'), true) ?: [];
        if ($stage === 'live' && count(array_intersect_key($checks, self::CHECKS)) < count(self::CHECKS)) {
            throw ValidationException::withMessages(['stage' => self::name($code).' can go live only when every check is ticked.']);
        }
        DB::table('voice_languages')->where('language', $code)->update([
            'stage' => $stage, 'notes' => $notes ?? $row->notes, 'updated_at' => now(),
            'live_at' => $stage === 'live' ? now() : null, 'live_by' => $stage === 'live' ? $by->id : null,
        ]);
        if ($stage !== 'live') {
            // Learners who chose it fall back to their screen language until it is live again (testers keep it while testing).
            $keep = $stage === 'testing' ? DB::table('voice_language_testers')->where('language', $code)->pluck('learner_profile_id')->all() : [];
            LearnerProfile::query()->where('voice_language', $code)->whereNotIn('id', $keep)->update(['voice_language' => null]);
        }
        activity('languages')->causedBy($by)->withProperties(['language' => $code, 'stage' => $stage, 'notes' => $notes])->event('voice_stage')->log(self::name($code).' voice: '.$stage);
    }

    /** @return list<array<string, mixed>> */
    public function overview(): array
    {
        $out = [];
        foreach (DB::table('voice_languages')->orderBy('language')->get() as $row) {
            $code = (string) $row->language;
            $out[] = [
                'code' => $code, 'name' => self::name($code), 'stage' => (string) $row->stage, 'notes' => $row->notes,
                'checks' => (object) (json_decode((string) ($row->checks ?? '{}'), true) ?: []),
                'live_at' => $row->live_at,
                'voice' => (array) app(SpeechService::class)->voiceFor($code),
                'samples' => self::SAMPLES[$code] ?? [],
                'testers' => DB::table('voice_language_testers')->join('learner_profiles', 'learner_profiles.id', '=', 'voice_language_testers.learner_profile_id')
                    ->where('voice_language_testers.language', $code)->orderBy('learner_profiles.first_name')->get(['learner_profiles.uuid', 'learner_profiles.first_name'])
                    ->map(fn ($t): array => ['uuid' => (string) $t->uuid, 'first_name' => (string) $t->first_name])->all(),
                'learners' => LearnerProfile::query()->where('voice_language', $code)->count(),
            ];
        }

        return $out;
    }
}
