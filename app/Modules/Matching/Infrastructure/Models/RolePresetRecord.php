<?php

namespace App\Modules\Matching\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RolePresetRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role preset: the label, ownership and the pointer to its active version.
 * The configuration itself lives on the immutable versions.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $owner_user_id
 * @property string $name
 * @property string|null $description
 * @property string|null $template_code
 * @property bool $enabled
 * @property int $priority
 * @property string|null $active_version_id
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'owner_user_id', 'name', 'description', 'template_code', 'enabled', 'priority', 'active_version_id', 'archived_at'])]
#[UseFactory(RolePresetRecordFactory::class)]
class RolePresetRecord extends Model
{
    /** @use HasFactory<RolePresetRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'role_presets';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'priority' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<RolePresetVersionRecord, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(RolePresetVersionRecord::class, 'preset_id');
    }
}
