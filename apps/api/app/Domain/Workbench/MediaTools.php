<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

use Illuminate\Support\Facades\Process;

/**
 * ffprobe/ffmpeg helpers for Make & show (Sprint 10B): the real duration of a
 * video or voice note, one frame of a video for the vision check, and audio
 * as 16 kHz mono WAV for transcription. Everything runs with a timeout on a
 * local file; nothing is fetched from the network.
 */
class MediaTools
{
    public function available(): bool
    {
        return Process::timeout(10)->run(['ffprobe', '-version'])->successful();
    }

    /** @return array{duration: ?float, video: bool, audio: bool} */
    public function probe(string $path): array
    {
        $r = Process::timeout(20)->run(['ffprobe', '-v', 'error', '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $path]);
        if (! $r->successful()) {
            return ['duration' => null, 'video' => false, 'audio' => false];
        }
        $j = (array) json_decode($r->output(), true);
        $types = array_column((array) ($j['streams'] ?? []), 'codec_type');

        return ['duration' => isset($j['format']['duration']) ? round((float) $j['format']['duration'], 1) : null, 'video' => in_array('video', $types, true), 'audio' => in_array('audio', $types, true)];
    }

    /** One JPEG frame from a video (at 1 s, or the first frame of a very short clip). */
    public function frame(string $path, float $at = 1.0): ?string
    {
        $out = tempnam(sys_get_temp_dir(), 'frame').'.jpg';
        $r = Process::timeout(30)->run(['ffmpeg', '-v', 'error', '-y', '-ss', (string) $at, '-i', $path, '-frames:v', '1', '-vf', 'scale=960:-2', $out]);
        if (! $r->successful() || ! is_file($out) || filesize($out) === 0) {
            $r = Process::timeout(30)->run(['ffmpeg', '-v', 'error', '-y', '-i', $path, '-frames:v', '1', '-vf', 'scale=960:-2', $out]);
        }
        $bytes = is_file($out) ? (string) file_get_contents($out) : '';
        @unlink($out);

        return $bytes !== '' ? $bytes : null;
    }

    /** 16 kHz mono WAV for speech-to-text. */
    public function wav(string $path): ?string
    {
        $out = tempnam(sys_get_temp_dir(), 'voice').'.wav';
        $r = Process::timeout(60)->run(['ffmpeg', '-v', 'error', '-y', '-i', $path, '-ac', '1', '-ar', '16000', $out]);
        $bytes = $r->successful() && is_file($out) ? (string) file_get_contents($out) : '';
        @unlink($out);

        return $bytes !== '' ? $bytes : null;
    }
}
