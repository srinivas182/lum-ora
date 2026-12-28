<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Learners\AgeWorld;
use Database\Factories\LearnerProfileFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $guardian_user_id
 * @property int|null $user_id
 * @property string $first_name
 * @property string|null $display_name
 * @property Carbon $date_of_birth
 * @property int|null $grade_id
 * @property array<string, mixed>|null $onboarding
 * @property Carbon|null $onboarded_at
 * @property bool $help_now_allowed
 * @property string $home_language
 * @property string|null $voice_language
 * @property int|null $break_minutes
 * @property array<string, mixed>|null $avatar
 * @property string|null $avatar_world
 * @property Carbon|null $avatar_updated_at
 */
class LearnerProfile extends Model
{
    /** @use HasFactory<LearnerProfileFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** Learners this age or older may have their own login, linked to the parent. */
    public const OWN_LOGIN_MIN_AGE = 13;

    /** Lumora serves ages 1 to 18. */
    public const MIN_AGE = 1;

    public const MAX_AGE = 18;

    /** A closed profile can be restored for this many days, then it is purged. */
    public const RESTORE_DAYS = 30;

    protected $fillable = ['guardian_user_id', 'user_id', 'first_name', 'display_name', 'date_of_birth', 'grade_id', 'home_language', 'province', 'avatar', 'status', 'onboarded_at', 'onboarding', 'daily_target', 'weekly_goal', 'daily_minutes', 'bedtime', 'lum_enabled', 'break_minutes'];

    /**
     * Only the public uuid column is a UUID; the primary key stays an integer.
     *
     * @return list<string>
     */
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
        return [
            'date_of_birth' => 'date',
            'avatar' => 'array',
            'avatar_updated_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'help_now_allowed' => 'boolean',
            'onboarding' => 'array',
            'daily_target' => 'integer',
            'weekly_goal' => 'integer',
            'daily_minutes' => 'integer',
            'lum_enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LearnerPlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(LearnerPlan::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    public function world(?Carbon $on = null): AgeWorld
    {
        return AgeWorld::forBirthDate($this->date_of_birth, $on);
    }

    public function age(?Carbon $on = null): int
    {
        return (int) $this->date_of_birth->diffInYears($on ?? Carbon::today());
    }
}
