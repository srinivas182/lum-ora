<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sponsor of Career Talks and competitions (Sprint 22B). Sponsors never receive learner data.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property ?string $logo_path
 * @property ?string $website
 * @property ?string $contact_name
 * @property ?string $contact_email
 * @property ?string $vat_number
 * @property ?string $address
 * @property string $status
 */
class Sponsor extends Model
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

    /** @return HasMany<Sponsorship, $this> */
    public function sponsorships(): HasMany
    {
        return $this->hasMany(Sponsorship::class);
    }
}
