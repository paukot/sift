<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Sources\Application\Data\DiscoveryCursor;
use DateTimeImmutable;

/**
 * The durable discovery position of one source (table source_cursors).
 *
 * - `position` and `pagesFetched` are the adapter's opaque cursor of the NEXT
 *   page to read (see cursor()); both are empty when the pass starts at page
 *   one.
 * - `runId` is the run that last advanced it. A run that finds its own id
 *   resumes its progress tallies; a run that finds another id continues the
 *   pass but starts its tallies at zero, and that pass can no longer count as
 *   complete (it did not start at page one in this run).
 * - `completed` is true once a pass reached the end of discovery. The cursor is
 *   then back at its initial position, `runId` names the run that finished the
 *   pass and `progress` keeps that run's final tallies, so a redelivery of the
 *   finished run does not discover again.
 * - `progress` is PollProgress::toState() of `runId`.
 * - `version` is the optimistic lock; 0 means no row is stored yet.
 */
final readonly class DiscoveryState
{
    /**
     * @param  array<string, int|bool>  $progress
     */
    public function __construct(
        public string $sourceId,
        public ?string $position,
        public int $pagesFetched,
        public ?string $runId,
        public bool $completed,
        public array $progress,
        public ?string $adapterVersion,
        public ?DateTimeImmutable $lastSuccessAt,
        public int $version = 0,
    ) {}

    public static function fresh(string $sourceId): self
    {
        return new self($sourceId, null, 0, null, false, [], null, null, 0);
    }

    /**
     * @param  array<string, int|bool>  $progress
     */
    public static function at(string $sourceId, DiscoveryCursor $cursor, ?string $runId, bool $completed, array $progress, ?string $adapterVersion, ?DateTimeImmutable $lastSuccessAt, int $version): self
    {
        return new self($sourceId, $cursor->position, $cursor->pagesFetched, $runId, $completed, $progress, $adapterVersion, $lastSuccessAt, $version);
    }

    public function cursor(): DiscoveryCursor
    {
        return new DiscoveryCursor($this->position, $this->pagesFetched);
    }

    /**
     * A pass is in progress when the cursor sits past the first page.
     */
    public function isMidPass(): bool
    {
        return ! $this->completed && ! $this->cursor()->isInitial();
    }
}
