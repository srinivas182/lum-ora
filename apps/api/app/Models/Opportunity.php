<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An opportunity: job shadowing or an internship. From Sprint 21A, listings
 * come from vetted partner organisations and HQ reviews each one.
 *
 * @property int $id
 * @property ?string $uuid
 * @property string $type job_shadowing or internship
 * @property string $title
 * @property string $organisation
 * @property ?string $province
 * @property ?int $min_age
 * @property ?int $max_age
 * @property ?Carbon $closes_on
 * @property ?string $url
 * @property string $status draft, in_review, changes_requested, published, closed
 * @property ?int $partner_id
 * @property ?int $partner_supervisor_id
 * @property ?string $description
 * @property list<string>|null $careers
 * @property list<string>|null $grades
 * @property ?string $town
 * @property bool $virtual
 * @property ?string $address
 * @property ?Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property bool $flexible
 * @property ?int $days
 * @property ?string $day_start
 * @property ?string $day_end
 * @property ?int $places
 * @property ?string $bring
 * @property ?string $review_note
 * @property ?Carbon $published_at
 * @property-read ?Partner $partner
 * @property-read ?PartnerSupervisor $supervisor
 */
class Opportunity extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (Opportunity $o): void {
            $o->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return ['closes_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date', 'careers' => 'array', 'grades' => 'array', 'virtual' => 'boolean', 'flexible' => 'boolean', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<PartnerSupervisor, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(PartnerSupervisor::class, 'partner_supervisor_id');
    }
}
