<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Download my child's data" (POPIA access right). The file is kept for 7 days.
 *
 * @property string $id
 * @property int $learner_profile_id
 * @property int $requested_by_user_id
 * @property string $status
 * @property string|null $file_path
 * @property Carbon|null $ready_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
class DataExportRequest extends Model
{
    use HasUuids;

    public const KEEP_DAYS = 7;

    protected $guarded = [];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'ready' && $this->file_path !== null && $this->expires_at?->isFuture() === true;
    }
}
