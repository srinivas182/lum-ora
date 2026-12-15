<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $grade_id
 * @property int $subject_id
 * @property int $term
 * @property int $sequence
 * @property string $title
 * @property string $status
 */
class Topic extends Model
{
    use HasUuids;

    protected $fillable = ['grade_id', 'subject_id', 'term', 'sequence', 'title', 'summary', 'caps_reference', 'status'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
