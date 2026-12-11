<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\IngestionErrorRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A classified, sanitized failure of one ingestion run.
 *
 * @property string $id
 * @property string $ingestion_run_id
 * @property string|null $listing_reference
 * @property string $failure_category
 * @property string $code
 * @property string $message
 * @property array<array-key, mixed> $context
 * @property bool $retryable
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['ingestion_run_id', 'listing_reference', 'failure_category', 'code', 'message', 'context', 'retryable', 'occurred_at'])]
#[UseFactory(IngestionErrorRecordFactory::class)]
class IngestionErrorRecord extends Model
{
    /** @use HasFactory<IngestionErrorRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'ingestion_errors';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'retryable' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<IngestionRunRecord, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(IngestionRunRecord::class, 'ingestion_run_id');
    }
}
