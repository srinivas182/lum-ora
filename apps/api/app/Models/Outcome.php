<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $topic_id
 * @property string|null $code
 * @property string $statement
 * @property int $sort
 */
final class Outcome extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];
}
