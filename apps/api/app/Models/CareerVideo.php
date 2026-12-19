<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A career's AI presenter video for one age format (Sprint 8D).
 *
 * @property int $id
 * @property string $uuid
 * @property int $career_id
 * @property string $world
 * @property string $status
 * @property array<string, string> $script
 * @property ?array<string, mixed> $checks
 * @property ?string $provider
 * @property ?string $provider_video_id
 * @property ?string $avatar_id
 * @property ?string $video_path
 * @property ?string $poster_path
 * @property ?string $duration
 * @property ?string $error
 * @property int $attempts
 * @property ?Carbon $render_started_at
 * @property ?Carbon $ready_at
 */
class CareerVideo extends Model
{
    use HasUuids;

    public const WORLDS = ['rising' => 150, 'future' => 220]; // target words (≈60 s and ≈90 s)

    protected $fillable = ['career_id', 'world', 'status', 'script', 'checks', 'provider', 'provider_video_id', 'avatar_id', 'video_path', 'poster_path', 'duration', 'error', 'attempts', 'render_started_at', 'ready_at'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['script' => 'array', 'checks' => 'array', 'render_started_at' => 'datetime', 'ready_at' => 'datetime'];
    }

    /** @return BelongsTo<Career, $this> */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }
}
