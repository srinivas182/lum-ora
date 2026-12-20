<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int $challenge_id
 * @property int $version
 * @property array<array-key, mixed> $design build: list of parts; lab: {trials, answer}; make: {evidence, reflection}
 * @property ?array<string, mixed> $result
 * @property int $tests_run
 * @property int $hints_used
 * @property ?Carbon $passed_at
 */
class ChallengeAttempt extends Model
{
    use HasUuids;

    protected $fillable = ['learner_profile_id', 'challenge_id', 'version', 'design', 'result', 'tests_run', 'hints_used', 'passed_at'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['design' => 'array', 'result' => 'array', 'passed_at' => 'datetime'];
    }

    /** @return BelongsTo<Challenge, $this> */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }
}
