<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An avatar item from the shared catalogue (packages/avatar). Earned or
 * given, never bought.
 *
 * @property int $id
 * @property string $key
 * @property string $slot
 * @property string $name
 * @property string $unlock_rule
 * @property string|null $min_world
 * @property string|null $milestone
 * @property string|null $hint
 * @property int $sort
 * @property bool $active
 */
final class AvatarItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }
}
