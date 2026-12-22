<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person at a partner who will meet learners; vetted with ID and police clearance (Sprint 21A, S21-2).
 *
 * @property int $id
 * @property int $partner_id
 * @property string $name
 * @property ?string $job_title
 * @property ?string $work_phone
 * @property string $status pending, approved, rejected
 * @property-read Partner $partner
 */
class PartnerSupervisor extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
