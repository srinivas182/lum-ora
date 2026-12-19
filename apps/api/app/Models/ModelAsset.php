<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A licensed 3D model (glTF/GLB) for Workbench challenges (Sprint 9D, S9-5).
 * Only `approved` models with a licence record can be used.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $path
 * @property int $bytes
 * @property string $licence
 * @property ?string $source_url
 * @property ?string $attribution
 * @property ?string $proof_path
 * @property string $status
 * @property ?int $approved_by
 */
class ModelAsset extends Model
{
    use HasUuids;

    public const LICENCES = ['cc0', 'cc-by', 'purchased', 'own'];

    protected $fillable = ['name', 'path', 'bytes', 'licence', 'source_url', 'attribution', 'proof_path', 'status', 'approved_by'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
