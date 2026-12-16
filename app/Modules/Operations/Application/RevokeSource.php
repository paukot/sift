<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\DiagnosticsStore;
use App\Modules\Ingestion\Application\PurgeRawArtifactsForSource;
use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Application\PurgeListingText;
use App\Modules\Listings\Application\RetireSourceListings;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Operations\Application\Contracts\RetentionLog;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\UnknownSource;
use App\Shared\Clock\Clock;

/**
 * Withdraws a source for good (docs/02, section 5, and docs/09, section 3).
 *
 * The order matters: the source is switched off and its policy revoked first,
 * so nothing new is fetched or queued while its stored text is deleted. Every
 * step is idempotent, so a revocation that failed half way is simply run again.
 * Titles, structured facts, daily aggregates and the owner's own notes and
 * statuses are kept.
 */
final readonly class RevokeSource
{
    public function __construct(
        private SourceRepository $sources,
        private SetSourceEnabled $setEnabled,
        private GetEffectivePolicy $effectivePolicy,
        private PublishSourcePolicyVersion $publish,
        private PurgeRawArtifactsForSource $purgeRaw,
        private PurgeListingText $purgeText,
        private SnapshotRepository $snapshots,
        private RetireSourceListings $retire,
        private DiagnosticsStore $diagnostics,
        private NotificationOutboxRepository $outbox,
        private RetentionLog $log,
        private Clock $clock,
    ) {}

    /**
     * @return array<string, int>
     *
     * @throws UnknownSource
     */
    public function __invoke(string $sourceCode, string $reason): array
    {
        $source = $this->sources->identityOf($sourceCode) ?? throw UnknownSource::withCode($sourceCode);

        ($this->setEnabled)($sourceCode, false);

        $policy = ($this->effectivePolicy)($sourceCode);

        if ($policy !== null && $policy->terms->status !== SourcePolicyStatus::Revoked) {
            ($this->publish)($sourceCode, $policy->terms->revoked($reason, $this->clock->now()->toDateTimeImmutable()));
        }

        $counts = [
            'raw_artifacts_deleted' => ($this->purgeRaw)($source->id),
            'descriptions_deleted' => ($this->purgeText)($source->id),
            'snapshots_redacted' => $this->snapshots->redactForSource($source->id),
            'quarantine_deleted' => $this->diagnostics->deleteQuarantineForSource($source->id),
            'notifications_scrubbed' => $this->outbox->scrubForSource($source->id),
            'listings_retired' => ($this->retire)($source->id),
        ];

        $this->log->record('revocation', $sourceCode, $reason, $counts);

        return $counts;
    }
}
