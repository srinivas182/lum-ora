<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A teen (13+) asked a parent to set up their Lumora account. Only the parent
 * can create the profile and give consent.
 *
 * @property string $id
 * @property string $token_hash
 * @property string $teen_first_name
 * @property Carbon $teen_date_of_birth
 * @property string|null $teen_contact
 * @property string $parent_destination
 * @property string $parent_destination_masked
 * @property int|null $accepted_by_user_id
 * @property int|null $learner_profile_id
 * @property Carbon|null $accepted_at
 * @property Carbon $expires_at
 */
class ParentInvitation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['token_hash', 'teen_contact', 'parent_destination'];

    protected function casts(): array
    {
        return [
            'teen_date_of_birth' => 'date',
            'teen_contact' => 'encrypted',
            'parent_destination' => 'encrypted',
            'accepted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }
}
