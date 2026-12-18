<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Consent\ConsentPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Consent wording per policy version, purpose and language. Stored in the
 * database so legal changes need no deploy. Drafts are shown with a
 * "Draft – pending legal review" label.
 *
 * @property int $id
 * @property string $policy_version
 * @property ConsentPurpose $purpose
 * @property string $locale
 * @property string $title
 * @property string $body
 * @property bool $is_draft
 * @property Carbon|null $published_at
 */
class ConsentText extends Model
{
    protected $fillable = ['policy_version', 'purpose', 'locale', 'title', 'body', 'is_draft', 'published_at'];

    protected function casts(): array
    {
        return [
            'purpose' => ConsentPurpose::class,
            'is_draft' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
