<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A career in the library (Sprint 1 table, extended in Sprint 8B).
 * `name`, `about`, `day` are {en, zu}; `skills` is {en: [...], zu: [...]}.
 * Status: draft (not yet written or checked), published, withdrawn.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property ?string $ofo_code
 * @property ?array<string, string> $name
 * @property ?array<string, string> $about
 * @property ?array<string, string> $day
 * @property ?array<string, list<string>> $skills
 * @property ?int $nqf_min
 * @property ?int $nqf_max
 * @property ?string $demand
 * @property string $status
 * @property string $source_type
 * @property ?array<int, array<string, string>> $sources
 * @property ?array<string, mixed> $checks
 * @property ?Carbon $checked_at
 * @property ?string $helper_icon
 */
class Career extends Model
{
    protected $fillable = ['slug', 'title', 'summary', 'strengths', 'demand', 'status', 'ofo_code', 'name', 'about', 'day', 'skills', 'nqf_min', 'nqf_max', 'sources', 'checked_at', 'source_type', 'checks', 'helper_icon'];

    protected function casts(): array
    {
        return ['strengths' => 'array', 'name' => 'array', 'about' => 'array', 'day' => 'array', 'skills' => 'array', 'sources' => 'array', 'checks' => 'array', 'checked_at' => 'date'];
    }

    /** @return BelongsToMany<Programme, $this> */
    public function programmes(): BelongsToMany
    {
        return $this->belongsToMany(Programme::class);
    }

    /** @return HasMany<CareerPath, $this> */
    public function paths(): HasMany
    {
        return $this->hasMany(CareerPath::class)->orderBy('position');
    }

    /** @return array<string, float> */
    public function areaWeights(): array
    {
        $out = [];
        foreach (DB::table('career_areas')->where('career_id', $this->id)->get() as $r) {
            $out[(string) $r->area] = (float) $r->weight;
        }

        return $out;
    }

    public function label(string $lang = 'en'): string
    {
        return (string) ($this->name[$lang] ?? $this->name['en'] ?? $this->title);
    }
}
