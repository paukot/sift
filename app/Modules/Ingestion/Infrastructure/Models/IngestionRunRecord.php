<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunTrigger;
use Carbon\CarbonImmutable;
use Database\Factories\IngestionRunRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row per ingestion run. Phase 1 stores counters and errors only. The
 * unique idempotency_key is the database-level guarantee of one run per slot.
 *
 * @property string $id
 * @property string $source_id
 * @property string $source_policy_id
 * @property string|null $adapter_version
 * @property string $correlation_id
 * @property RunTrigger $trigger
 * @property IngestionRunStatus $status
 * @property string $idempotency_key
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $retry_not_before
 * @property int $requests_count
 * @property int $discovered_count
 * @property int $created_count
 * @property int $changed_count
 * @property int $unchanged_count
 * @property int $missing_count
 * @property int $error_count
 * @property array<string, scalar|null> $metrics
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_id', 'source_policy_id', 'adapter_version', 'correlation_id', 'trigger', 'status', 'idempotency_key',
    'started_at', 'finished_at', 'retry_not_before', 'requests_count', 'discovered_count', 'created_count', 'changed_count',
    'unchanged_count', 'missing_count', 'error_count', 'metrics',
])]
#[UseFactory(IngestionRunRecordFactory::class)]
class IngestionRunRecord extends Model
{
    /** @use HasFactory<IngestionRunRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'ingestion_runs';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => RunTrigger::class,
            'status' => IngestionRunStatus::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'retry_not_before' => 'immutable_datetime',
            'metrics' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<IngestionErrorRecord, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(IngestionErrorRecord::class, 'ingestion_run_id');
    }
}
