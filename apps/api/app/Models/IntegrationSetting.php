<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\IntegrationCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $provider
 * @property IntegrationCategory $category
 * @property array<string, mixed>|null $credentials
 * @property bool $enabled
 * @property bool $is_primary
 * @property string $mode
 * @property Carbon|null $last_tested_at
 * @property bool|null $last_test_ok
 * @property string|null $last_test_message
 */
class IntegrationSetting extends Model
{
    protected $fillable = ['provider', 'category', 'credentials', 'enabled', 'is_primary', 'mode', 'updated_by'];

    /** Credentials never leave the server in JSON or Inertia props. */
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'category' => IntegrationCategory::class,
            'credentials' => 'encrypted:array',
            'enabled' => 'boolean',
            'is_primary' => 'boolean',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }
}
