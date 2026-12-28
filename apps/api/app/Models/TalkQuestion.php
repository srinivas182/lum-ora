<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's question at a Career Talk, moderated before the speaker sees it (Sprint 22A).
 *
 * @property int $id
 * @property int $career_talk_id
 * @property int $learner_profile_id
 * @property string $text
 * @property string $status pending, approved, answered, rejected
 * @property Carbon $created_at
 * @property-read LearnerProfile $learner
 */
class TalkQuestion extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
