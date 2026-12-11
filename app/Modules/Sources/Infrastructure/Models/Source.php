<?php

namespace App\Modules\Sources\Infrastructure\Models;

use App\Modules\Sources\Domain\SourcePolicyStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A job board registered with the application. Shared market data: no tenant.
 *
 * `enabled` is the kill switch and `policy_status` mirrors the open policy
 * version's status. Both are written only by the Sources application actions.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $base_url
 * @property bool $enabled
 * @property string $health_status
 * @property SourcePolicyStatus $policy_status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['code', 'name', 'base_url', 'enabled', 'health_status', 'policy_status'])]
#[UseFactory(SourceFactory::class)]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory, HasUuids;

    protected $table = 'sources';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'policy_status' => SourcePolicyStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SourcePolicyRecord, $this>
     */
    public function policies(): HasMany
    {
        return $this->hasMany(SourcePolicyRecord::class, 'source_id');
    }

    /**
     * The open (not yet closed) policy version. The partial unique index
     * source_policies_one_open_version_idx guarantees there is at most one.
     *
     * @return HasOne<SourcePolicyRecord, $this>
     */
    public function openPolicy(): HasOne
    {
        return $this->hasOne(SourcePolicyRecord::class, 'source_id')->whereNull('effective_to');
    }
}
