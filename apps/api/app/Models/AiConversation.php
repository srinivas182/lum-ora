<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Lum AI conversation (Sprint 5C).
 *
 * @property int $id
 * @property string $uuid
 * @property int $learner_profile_id
 * @property int|null $topic_id
 * @property string $context_type
 * @property string|null $context_ref
 * @property bool $saved
 * @property bool $flagged
 * @property Carbon|null $reviewed_at
 * @property int|null $reviewed_by
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 */
final class AiConversation extends Model
{
    use HasUuids;

    protected $fillable = ['learner_profile_id', 'topic_id', 'context_type', 'context_ref', 'saved', 'flagged', 'reviewed_at', 'reviewed_by', 'last_message_at'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['saved' => 'boolean', 'flagged' => 'boolean', 'last_message_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /** @return HasMany<AiMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
