<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\DiagnosticsStore;
use App\Modules\Listings\Application\ExpireListingContent;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Operations\Application\Contracts\RetentionLog;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * The daily retention sweep (docs/09, section 6). Safe to repeat: what is
 * already gone is not counted again. Raw bodies have their own expiry and are
 * pruned by `ingestion:prune-raw`.
 */
final readonly class PurgeExpiredData
{
    public function __construct(
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private ExpireListingContent $expireContent,
        private DiagnosticsStore $diagnostics,
        private NotificationOutboxRepository $outbox,
        private RetentionLog $log,
        private Clock $clock,
    ) {}

    /**
     * @param  array{normalized_days: int, diagnostics_days: int, notification_payload_days: int, delivery_metadata_days: int}  $retention
     * @return array<string, int>
     */
    public function __invoke(array $retention): array
    {
        $counts = ['snapshots_redacted' => 0, 'observations_deleted' => 0];

        foreach ($this->sources->all() as $source) {
            $policy = ($this->effectivePolicy)($source->code);
            // The stricter of the global default and the source policy wins.
            $days = min($retention['normalized_days'], $policy->terms->normalizedHistoryRetentionDays ?? $retention['normalized_days']);

            foreach (($this->expireContent)($source->id, $this->daysAgo($days)) as $key => $count) {
                $counts[$key] += $count;
            }
        }

        $counts += $this->diagnostics->deleteBefore($this->daysAgo($retention['diagnostics_days']));
        $counts['payloads_scrubbed'] = $this->outbox->scrubPayloadsBefore($this->daysAgo($retention['notification_payload_days']));
        $counts['attempts_deleted'] = $this->outbox->deleteAttemptsBefore($this->daysAgo($retention['delivery_metadata_days']));

        $this->log->record('scheduled', null, null, $counts);

        return $counts;
    }

    private function daysAgo(int $days): DateTimeImmutable
    {
        return $this->clock->now()->toDateTimeImmutable()->modify('-'.$days.' days');
    }
}
