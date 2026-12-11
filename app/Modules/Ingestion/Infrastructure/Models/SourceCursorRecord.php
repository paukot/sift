<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One durable cursor per (source, kind). `value` is the serialized
 * DiscoveryState and `version` the optimistic lock.
 *
 * @property string $id
 * @property string $source_id
 * @property string $kind
 * @property array<string, mixed> $value
 * @property string|null $adapter_version
 * @property CarbonImmutable|null $last_success_at
 * @property int $version
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['source_id', 'kind', 'value', 'adapter_version', 'last_success_at', 'version'])]
class SourceCursorRecord extends Model
{
    use HasUuids;

    public const KIND_DISCOVERY = 'discovery';

    protected $table = 'source_cursors';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'array',
            'last_success_at' => 'immutable_datetime',
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
