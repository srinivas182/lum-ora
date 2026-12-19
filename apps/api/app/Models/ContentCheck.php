<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $content_version_id
 * @property string $check
 * @property string $result
 * @property array<string, mixed>|null $details
 * @property string|null $model
 * @property Carbon $created_at
 */
final class ContentCheck extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
