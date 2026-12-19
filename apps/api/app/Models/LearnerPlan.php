<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $learner_profile_id
 * @property int $grade_id
 * @property int $year
 * @property int $term
 * @property string $status
 * @property string $reason
 */
final class LearnerPlan extends Model
{
    protected $guarded = ['id'];
}
