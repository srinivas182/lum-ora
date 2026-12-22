<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A partner organisation that hosts job shadowing and internships (Sprint 21A).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $type
 * @property ?string $registration_number
 * @property ?string $province
 * @property ?string $town
 * @property ?string $website
 * @property ?string $about
 * @property string $status
 * @property ?Carbon $submitted_at
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property-read Collection<int, PartnerSupervisor> $supervisors
 * @property-read Collection<int, PartnerDocument> $documents
 * @property-read Collection<int, User> $users
 */
class Partner extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return HasMany<PartnerSupervisor, $this> */
    public function supervisors(): HasMany
    {
        return $this->hasMany(PartnerSupervisor::class);
    }

    /** @return HasMany<PartnerDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PartnerDocument::class);
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'partner_users')->withPivot('role')->withTimestamps();
    }
}
