<?php

namespace App\Modules\Operations\Infrastructure\Persistence;

use App\Modules\Operations\Application\Contracts\RetentionLog;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

final readonly class DatabaseRetentionLog implements RetentionLog
{
    public function __construct(
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function record(string $kind, ?string $sourceCode, ?string $reason, array $counts): void
    {
        DB::table('retention_runs')->insert([
            'id' => (string) Str::uuid7(),
            'kind' => $kind,
            'source_code' => $sourceCode,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            'counts' => json_encode($counts, JSON_THROW_ON_ERROR),
            'ran_at' => $this->clock->now(),
        ]);

        $this->logger->info('operations.retention.applied', ['kind' => $kind, 'source_code' => $sourceCode, ...$counts]);
    }
}
