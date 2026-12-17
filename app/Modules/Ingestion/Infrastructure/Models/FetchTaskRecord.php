<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use Carbon\CarbonImmutable;
use Database\Factories\FetchTaskRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the detail-fetch backlog. See the migration for its life cycle.
 *
 * @property string $id
 * @property string $source_id
 * @property string $ingestion_run_id
 * @property string $external_id
 * @property string $url
 * @property FetchTaskState $state
 * @property int $priority
 * @property int $attempts
 * @property int $max_attempts
 * @property CarbonImmutable|null $not_before
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $dispatched_at
 * @property CarbonImmutable|null $last_checked_at
 * @property array<string, mixed> $hints
 * @property string|null $last_error_code
 * @property FetchTaskOutcome|null $outcome
 * @property int|null $http_status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $finished_at
 * @property int $relevance
 * @property CarbonImmutable|null $source_lastmod
 */
#[Fillable([
    'source_id', 'ingestion_run_id', 'external_id', 'url', 'state', 'priority', 'attempts', 'max_attempts', 'not_before',
    'activated_at', 'dispatched_at', 'last_checked_at', 'hints', 'last_error_code', 'outcome', 'http_status', 'finished_at',
    'relevance', 'source_lastmod',
])]
#[UseFactory(FetchTaskRecordFactory::class)]
class FetchTaskRecord extends Model
{
    /** @use HasFactory<FetchTaskRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'ingestion_fetch_tasks';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => FetchTaskState::class,
            'outcome' => FetchTaskOutcome::class,
            'priority' => 'integer',
            'relevance' => 'integer',
            'source_lastmod' => 'immutable_datetime',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'http_status' => 'integer',
            'hints' => 'array',
            'not_before' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
