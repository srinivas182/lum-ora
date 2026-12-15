<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Opportunity extends Model
{
    protected $fillable = ['type', 'title', 'organisation', 'province', 'min_age', 'closes_on', 'url', 'status'];

    protected function casts(): array
    {
        return ['closes_on' => 'date'];
    }
}
