<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Career extends Model
{
    protected $fillable = ['slug', 'title', 'summary', 'strengths', 'demand', 'status'];

    protected function casts(): array
    {
        return ['strengths' => 'array'];
    }

    /** @return BelongsToMany<Programme, $this> */
    public function programmes(): BelongsToMany
    {
        return $this->belongsToMany(Programme::class);
    }
}
