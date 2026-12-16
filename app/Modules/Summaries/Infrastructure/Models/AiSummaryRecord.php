<?php

namespace App\Modules\Summaries\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $job_id
 * @property string $snapshot_id
 * @property array<string, mixed> $output
 * @property CarbonImmutable $generated_at
 * @property CarbonImmutable|null $invalidated_at
 * @property-read AiSummaryJobRecord $job
 */
final class AiSummaryRecord extends Model
{
    use HasUuids;

    protected $table = 'ai_summaries';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'output' => 'array',
            'generated_at' => 'immutable_datetime',
            'invalidated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AiSummaryJobRecord, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(AiSummaryJobRecord::class, 'job_id');
    }
}
