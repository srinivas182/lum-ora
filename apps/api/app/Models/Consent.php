<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Consent\ConsentPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only consent ledger entry. Updates and deletes are refused.
 *
 * @property int $id
 * @property int $learner_profile_id
 * @property int $guardian_user_id
 * @property ConsentPurpose $purpose
 * @property string $policy_version
 * @property bool $granted
 * @property Carbon $recorded_at
 */
class Consent extends Model
{
    public $timestamps = false;

    protected $fillable = ['learner_profile_id', 'guardian_user_id', 'changed_by_user_id', 'purpose', 'policy_version', 'granted', 'channel', 'source', 'ip_address', 'user_agent', 'recorded_at'];

    protected static function booted(): void
    {
        static::creating(function (Consent $consent): void {
            $consent->recorded_at ??= now();
        });
        static::updating(fn () => throw new LogicException('Consent records are append-only.'));
        static::deleting(fn () => throw new LogicException('Consent records are append-only.'));
    }

    protected function casts(): array
    {
        return [
            'purpose' => ConsentPurpose::class,
            'granted' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
