<?php

namespace App\Modules\Summaries\Infrastructure\Models;

use App\Modules\Summaries\Domain\SummaryJobStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $source_listing_id
 * @property string $snapshot_id
 * @property string $provider
 * @property string $model
 * @property string $prompt_version
 * @property int $schema_version
 * @property string $input_hash
 * @property string $cache_key
 * @property SummaryJobStatus $status
 * @property int $attempts
 * @property string|null $error_code
 * @property CarbonImmutable|null $not_before
 * @property CarbonImmutable $updated_at
 */
final class AiSummaryJobRecord extends Model
{
    use HasUuids;

    protected $table = 'ai_summary_jobs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SummaryJobStatus::class,
            'schema_version' => 'integer',
            'attempts' => 'integer',
            'not_before' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
