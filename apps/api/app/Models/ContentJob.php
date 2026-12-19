<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A bulk generation run for one topic and language.
 *
 * @property int $id
 * @property int $topic_id
 * @property string $language
 * @property string $status
 * @property int $requested
 * @property int $published
 * @property int $failed
 * @property string|null $note
 * @property int|null $requested_by_user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Topic $topic
 */
final class ContentJob extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
