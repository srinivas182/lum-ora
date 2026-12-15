<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bursary extends Model
{
    protected $fillable = ['name', 'provider', 'fields', 'requirements', 'opens_on', 'closes_on', 'url', 'status'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'opens_on' => 'date', 'closes_on' => 'date'];
    }
}
