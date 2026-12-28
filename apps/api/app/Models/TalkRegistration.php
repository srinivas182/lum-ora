<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's place at a Career Talk (Sprint 22A).
 *
 * @property int $id
 * @property int $career_talk_id
 * @property int $learner_profile_id
 * @property string $status awaiting_parent, registered, cancelled
 * @property ?string $approval_uuid
 * @property ?Carbon $joined_at
 * @property-read CareerTalk $talk
 * @property-read LearnerProfile $learner
 */
class TalkRegistration extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<CareerTalk, $this> */
    public function talk(): BelongsTo
    {
        return $this->belongsTo(CareerTalk::class, 'career_talk_id');
    }

    /** @return BelongsTo<LearnerProfile, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(LearnerProfile::class, 'learner_profile_id');
    }
}
