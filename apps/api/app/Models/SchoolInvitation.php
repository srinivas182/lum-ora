<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An emailed invitation to join a school's School Hub (Sprint 10D).
 *
 * @property int $id
 * @property int $school_id
 * @property string $email
 * @property string $role
 * @property string $token_hash
 * @property ?int $invited_by_user_id
 * @property Carbon $expires_at
 * @property ?Carbon $accepted_at
 * @property ?int $accepted_user_id
 * @property ?Carbon $revoked_at
 * @property Carbon $created_at
 * @property-read School $school
 */
class SchoolInvitation extends Model
{
    public const VALID_HOURS = 72;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
