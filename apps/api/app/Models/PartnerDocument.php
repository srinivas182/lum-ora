<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An encrypted vetting document of a partner or one of its supervisors (Sprint 21A).
 *
 * @property int $id
 * @property int $partner_id
 * @property ?int $partner_supervisor_id
 * @property string $kind
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $status pending, accepted, rejected
 * @property ?string $note
 * @property ?Carbon $reviewed_at
 * @property Carbon $created_at
 * @property-read Partner $partner
 */
class PartnerDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
