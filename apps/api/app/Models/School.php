<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A school using School Hub (Sprint 10D). Licensed by seats with an end date
 * (S10-7). Everything a school sees is reached through this model.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property ?string $emis_number
 * @property ?string $province
 * @property ?string $district
 * @property int $seats
 * @property Carbon $licence_ends_on
 * @property string $status
 * @property ?int $created_by_user_id
 * @property Carbon $created_at
 */
class School extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'emis_number', 'province', 'district', 'seats', 'licence_ends_on', 'status', 'created_by_user_id'];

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
        return ['licence_ends_on' => 'date', 'seats' => 'integer'];
    }

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    /** Active and within the licence (the last day counts). */
    public function isLicensed(): bool
    {
        return $this->status === 'active' && $this->licence_ends_on->endOfDay()->isFuture();
    }

    public function seatsUsed(): int
    {
        return DB::table('school_learners')->where('school_id', $this->id)->whereNull('left_at')->count();
    }
}
