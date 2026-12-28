<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sponsorship of a Career Talk or a competition, with its invoice (Sprint 22B).
 *
 * @property int $id
 * @property string $uuid
 * @property int $sponsor_id
 * @property string $kind talk or competition
 * @property int $ref_id
 * @property int $amount_cents
 * @property int $vat_cents
 * @property string $description
 * @property string $status draft, invoiced, paid, cancelled
 * @property ?string $invoice_number
 * @property ?Carbon $invoiced_at
 * @property ?Carbon $due_on
 * @property ?Carbon $paid_at
 * @property-read Sponsor $sponsor
 */
class Sponsorship extends Model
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

    protected function casts(): array
    {
        return ['invoiced_at' => 'datetime', 'due_on' => 'date', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Sponsor, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }
}
