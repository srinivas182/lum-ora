<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A teacher's application and profile (Sprint 16B).
 *
 * @property int $id
 * @property int $user_id
 * @property string $status
 * @property ?string $display_name
 * @property ?string $bio
 * @property list<string>|null $subjects
 * @property list<string>|null $grades
 * @property list<string>|null $languages
 * @property ?string $province
 * @property ?int $hourly_rate
 * @property ?string $sace_number
 * @property ?string $demo_url
 * @property ?string $demo_notes
 * @property array<string, int>|null $demo_scores
 * @property ?string $demo_review_note
 * @property ?Carbon $submitted_at
 * @property ?Carbon $decided_at
 * @property ?int $decided_by_user_id
 * @property ?Carbon $on_duty_until
 * @property ?string $decision_note
 * @property string $kind teacher or mentor (Sprint 20A)
 * @property ?string $job_title
 * @property ?string $organisation
 * @property list<string>|null $areas
 * @property list<string>|null $careers
 * @property bool $volunteer
 * @property-read User $user
 */
class TeacherProfile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['subjects' => 'array', 'grades' => 'array', 'languages' => 'array', 'demo_scores' => 'array', 'areas' => 'array', 'careers' => 'array', 'volunteer' => 'boolean', 'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'on_duty_until' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TeacherDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(TeacherDocument::class);
    }
}
