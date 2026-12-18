<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $kind
 * @property string|null $language
 * @property string|null $language_level
 * @property bool $is_active
 * @property-read Pivot|null $pivot Set when loaded through a grade
 */
class Subject extends Model
{
    protected $fillable = ['code', 'name', 'kind', 'language', 'language_level', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<Grade, $this> */
    public function grades(): BelongsToMany
    {
        return $this->belongsToMany(Grade::class)->withPivot(['is_compulsory', 'terms', 'selection']);
    }
}
