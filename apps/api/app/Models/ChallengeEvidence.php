<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A piece of Make & show evidence (Sprint 10B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $challenge_attempt_id
 * @property int $learner_profile_id
 * @property string $kind
 * @property string $path
 * @property ?string $poster_path
 * @property string $mime
 * @property int $bytes
 * @property ?string $duration
 * @property string $status
 * @property ?array<string, string> $reason
 * @property ?array<string, mixed> $checks
 * @property ?string $transcript
 */
class ChallengeEvidence extends Model
{
    use HasUuids;

    protected $table = 'challenge_evidence';

    public const KINDS = ['photo', 'video', 'voice'];

    protected $fillable = ['challenge_attempt_id', 'learner_profile_id', 'kind', 'path', 'poster_path', 'mime', 'bytes', 'duration', 'status', 'reason', 'checks', 'transcript'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['reason' => 'array', 'checks' => 'array'];
    }

    /** @return BelongsTo<ChallengeAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ChallengeAttempt::class, 'challenge_attempt_id');
    }
}
