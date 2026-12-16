<?php

namespace App\Modules\Operations\Presentation\Console;

use App\Modules\Operations\Application\PurgeExpiredData;
use Illuminate\Console\Command;

/**
 * Runs the retention sweep. Scheduled daily; each run is recorded.
 */
final class PurgeRetentionCommand extends Command
{
    protected $signature = 'retention:purge';

    protected $description = 'Delete or redact data that has passed its retention period';

    public function handle(PurgeExpiredData $purge): int
    {
        /** @var array{normalized_days: int, diagnostics_days: int, notification_payload_days: int, delivery_metadata_days: int} $retention */
        $retention = config()->array('sift.retention');

        foreach ($purge($retention) as $what => $count) {
            $this->components->twoColumnDetail(str_replace('_', ' ', $what), (string) $count);
        }

        return self::SUCCESS;
    }
}
