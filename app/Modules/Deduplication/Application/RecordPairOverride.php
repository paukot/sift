<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\DedupOverride;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records a permanent SAME or DIFFERENT pair override with user, timestamp,
 * reason and prior automatic evidence, and marks matching open candidates.
 */
final readonly class RecordPairOverride
{
    public function __construct(
        private DedupOverrideRepository $overrides,
        private DedupCandidateRepository $candidates,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $priorEvidence
     */
    public function __invoke(
        ListingPair $pair,
        OverrideKind $kind,
        string $userId,
        string $reason,
        array $priorEvidence = [],
        ?string $candidateId = null,
    ): DedupOverride {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new DeduplicationRejected('A reason is required to record a pair override.');
        }

        return DB::transaction(function () use ($pair, $kind, $userId, $trimmedReason, $priorEvidence, $candidateId): DedupOverride {
            $now = $this->clock->now()->toDateTimeImmutable();

            $override = $this->overrides->record(new NewDedupOverride(
                id: (string) Str::uuid7(),
                userId: $userId,
                pair: $pair,
                kind: $kind,
                reason: $trimmedReason,
                priorEvidence: $priorEvidence,
                createdAt: $now,
            ));

            $decision = $kind === OverrideKind::Same
                ? CandidateUserDecision::Same
                : CandidateUserDecision::Different;

            if ($candidateId !== null) {
                $this->candidates->markDecided($candidateId, $decision, $userId, $now);
            }

            $this->candidates->markOpenCandidatesForPair($pair, $decision, $userId, $now);

            return $override;
        });
    }
}
