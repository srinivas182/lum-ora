<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A class in a school (Sprint 10D) with a 6-character code that families use
 * to link an existing Lumora profile.
 *
 * @property int $id
 * @property string $uuid
 * @property int $school_id
 * @property string $name
 * @property ?int $grade_id
 * @property string $code
 * @property ?int $educator_user_id
 * @property ?Carbon $archived_at
 * @property-read School $school
 * @property-read ?Grade $grade
 */
class SchoolClass extends Model
{
    use HasUuids;

    /** No 0/O, 1/I/L: easy to read aloud and type. */
    public const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $fillable = ['school_id', 'name', 'grade_id', 'code', 'educator_user_id', 'archived_at'];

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
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
