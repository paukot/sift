<?php

namespace App\Modules\Matching\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RolePresetVersionRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable version of a preset. A database trigger refuses every change
 * except the first setting of `activated_at`.
 *
 * @property string $id
 * @property string $preset_id
 * @property int $version
 * @property array<string, mixed> $configuration
 * @property string $configuration_hash
 * @property string $matcher_version
 * @property string $ranking_version
 * @property string $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $activated_at
 */
#[Fillable(['preset_id', 'version', 'configuration', 'configuration_hash', 'matcher_version', 'ranking_version', 'created_by', 'created_at', 'activated_at'])]
#[UseFactory(RolePresetVersionRecordFactory::class)]
class RolePresetVersionRecord extends Model
{
    /** @use HasFactory<RolePresetVersionRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'role_preset_versions';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'configuration' => 'array',
            'created_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<RolePresetRecord, $this>
     */
    public function preset(): BelongsTo
    {
        return $this->belongsTo(RolePresetRecord::class, 'preset_id');
    }
}
