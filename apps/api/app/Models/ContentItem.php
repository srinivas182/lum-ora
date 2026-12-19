<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One piece of learning content for a topic in one language: an explanation,
 * a worked example or a practice question. Learners only ever receive its
 * published version.
 *
 * @property int $id
 * @property string $uuid
 * @property int $topic_id
 * @property string $type
 * @property int|null $difficulty
 * @property string $language
 * @property string $status
 * @property int|null $current_version_id
 * @property int|null $published_version_id
 * @property string $source
 * @property int $attempts
 * @property int $reports_count
 * @property string|null $interaction
 * @property list<string>|null $skills
 * @property string|null $bloom
 * @property int|null $estimated_seconds
 * @property bool $calculator
 * @property string|null $stem_key
 * @property int|null $replaces_id
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property-read Topic $topic
 * @property-read ContentVersion|null $currentVersion
 * @property-read ContentVersion|null $publishedVersion
 */
final class ContentItem extends Model
{
    use HasUuids;

    public const TYPES = ['explanation', 'worked_example', 'practice_item'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'skills' => 'array', 'calculator' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'current_version_id');
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'published_version_id');
    }

    /** @return HasMany<ContentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class)->orderByDesc('number');
    }

    /** @return HasMany<ContentReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class);
    }
}
