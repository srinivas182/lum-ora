<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A live Career Talk (Sprint 22A): a watch-only webinar with a speaker and an HQ moderator.
 *
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string $about
 * @property string $speaker_name
 * @property ?string $speaker_title
 * @property ?string $speaker_org
 * @property list<string>|null $careers
 * @property int $age_from
 * @property int $age_to
 * @property Carbon $starts_at
 * @property int $minutes
 * @property int $capacity
 * @property string $status draft, scheduled, ended, cancelled
 * @property ?string $speaker_token_hash
 * @property ?string $room
 * @property ?Carbon $speaker_joined_at
 * @property int $peak_viewers
 * @property ?string $egress_id
 * @property ?string $recording_key
 * @property ?string $recording_status
 * @property bool $recording_hidden
 * @property int $recording_views
 * @property bool $reminded_day
 * @property bool $reminded_soon
 */
class CareerTalk extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return ['careers' => 'array', 'starts_at' => 'datetime', 'speaker_joined_at' => 'datetime', 'recording_hidden' => 'boolean', 'reminded_day' => 'boolean', 'reminded_soon' => 'boolean'];
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }

    /** @return HasMany<TalkRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(TalkRegistration::class);
    }

    /** @return HasMany<TalkQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(TalkQuestion::class);
    }
}
