<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message in a Lum AI conversation (Sprint 5C).
 *
 * @property int $id
 * @property string $uuid
 * @property int $ai_conversation_id
 * @property int $learner_profile_id
 * @property string $role
 * @property string $text
 * @property string $input
 * @property string|null $image_path
 * @property int|null $rung
 * @property array<int, array<string, mixed>>|null $sources
 * @property array<string, mixed>|null $flags
 * @property array<string, mixed>|null $extras
 * @property string|null $feedback
 * @property string|null $feedback_reason
 * @property string|null $provider
 * @property string|null $model
 * @property int $tokens_in
 * @property int $tokens_out
 * @property int $cost_micro_usd
 * @property Carbon $created_at
 */
final class AiMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['ai_conversation_id', 'learner_profile_id', 'role', 'text', 'input', 'image_path', 'rung', 'sources', 'extras', 'flags', 'feedback', 'feedback_reason', 'provider', 'model', 'tokens_in', 'tokens_out', 'cost_micro_usd'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<AiConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sources' => 'array', 'extras' => 'array', 'flags' => 'array', 'created_at' => 'datetime'];
    }
}
