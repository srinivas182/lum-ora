<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An encrypted vetting document (Sprint 16B).
 *
 * @property int $id
 * @property int $teacher_profile_id
 * @property string $kind
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $status
 * @property ?string $note
 * @property ?int $reviewed_by_user_id
 * @property ?Carbon $reviewed_at
 */
class TeacherDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }
}
