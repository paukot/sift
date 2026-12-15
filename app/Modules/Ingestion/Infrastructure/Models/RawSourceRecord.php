<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $source_id
 * @property string $ingestion_run_id
 * @property string|null $external_id
 * @property string $canonical_url
 * @property string $content_hash
 * @property string|null $content_type
 * @property string $storage_key
 * @property int $byte_size
 * @property array<string, mixed> $http_meta
 * @property CarbonImmutable $retrieved_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_id', 'ingestion_run_id', 'external_id', 'canonical_url', 'content_hash',
    'content_type', 'storage_key', 'byte_size', 'http_meta', 'retrieved_at', 'expires_at', 'deleted_at',
])]
class RawSourceRecord extends Model
{
    use HasUuids;

    protected $table = 'raw_source_records';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'http_meta' => 'array',
            'retrieved_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
