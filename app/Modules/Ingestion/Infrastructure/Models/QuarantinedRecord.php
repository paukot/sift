<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use Carbon\CarbonImmutable;
use Database\Factories\QuarantinedRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $source_id
 * @property string $ingestion_run_id
 * @property string|null $external_id
 * @property string|null $url
 * @property QuarantineStage $stage
 * @property string $failure_category
 * @property string $reason_code
 * @property string $message
 * @property array<string, mixed> $context
 * @property string|null $content_hash
 * @property string|null $raw_record_id
 * @property QuarantineStatus $status
 * @property int $occurrences
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolved_by_run_id
 * @property string|null $resolution_note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_id', 'ingestion_run_id', 'external_id', 'url', 'stage', 'failure_category', 'reason_code',
    'message', 'context', 'content_hash', 'raw_record_id', 'status', 'occurrences',
    'first_seen_at', 'last_seen_at', 'resolved_at', 'resolved_by_run_id', 'resolution_note',
])]
#[UseFactory(QuarantinedRecordFactory::class)]
class QuarantinedRecord extends Model
{
    /** @use HasFactory<QuarantinedRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'quarantined_records';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => QuarantineStage::class,
            'context' => 'array',
            'status' => QuarantineStatus::class,
            'occurrences' => 'integer',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
