<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sign-up campaign (Sprint 24B, S24-6): a code with an optional plan reward for new families.
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $name
 * @property string $source
 * @property string|null $reward_plan
 * @property int $reward_days
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property int|null $max_uses
 * @property string $status
 * @property int|null $created_by
 */
class Campaign extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isOpen(): bool
    {
        $today = now('Africa/Johannesburg')->startOfDay();

        return $this->status === 'active' && ($this->starts_on === null || $this->starts_on->lte($today)) && ($this->ends_on === null || $this->ends_on->gte($today))
            && ($this->max_uses === null || Referral::query()->where('campaign_id', $this->id)->count() < $this->max_uses);
    }
}
