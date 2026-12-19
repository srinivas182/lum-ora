<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $content_item_id
 * @property int|null $content_version_id
 * @property int|null $learner_profile_id
 * @property int|null $reported_by_user_id
 * @property string $reason
 * @property string|null $details
 * @property Carbon|null $resolved_at
 * @property string|null $resolution
 * @property Carbon $created_at
 */
final class ContentReport extends Model
{
    public const REASONS = ['wrong_answer', 'confusing', 'typo', 'inappropriate', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
