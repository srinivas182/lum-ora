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
 * @property string $home_language
 * @property array<string, mixed>|null $avatar
 */
class LearnerProfile extends Model
{
    /** @use HasFactory<LearnerProfileFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['guardian_user_id', 'user_id', 'first_name', 'display_name', 'date_of_birth', 'grade_id', 'home_language', 'province', 'avatar', 'status', 'onboarded_at'];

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
            'onboarded_at' => 'datetime',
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
