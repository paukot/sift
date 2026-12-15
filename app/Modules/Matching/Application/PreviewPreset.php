<?php

namespace App\Modules\Matching\Application;

use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetPreview;
use App\Modules\Matching\Application\Data\PreviewSample;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\PresetEvaluator;
use App\Shared\Clock\Clock;
use LogicException;

/**
 * Shows what a preset configuration would select from the listings stored now
 * (docs/06, section 7) before anything depends on it. It runs the same pure
 * evaluator the pipeline runs, over the current snapshot of every live listing,
 * and keeps only counts and a few samples in memory.
 *
 * It has no way to write: it takes no evaluation, feed or notification
 * repository, so a preview cannot leave evaluations, feed rows or alerts
 * behind, and a draft that is never saved leaves no trace at all.
 */
final readonly class PreviewPreset
{
    public const SAMPLE_SIZE = 10;

    private const CHUNK_SIZE = 200;

    private const ALERT_WINDOW_DAYS = 7;

    public function __construct(
        private SnapshotFactsReader $snapshots,
        private PresetRepository $presets,
        private PresetConfigurationParser $parser,
        private PresetTermChecker $termChecker,
        private BuildEvaluationInput $buildInput,
        private PresetEvaluator $evaluator,
        private Clock $clock,
    ) {}

    /**
     * @param  array<array-key, mixed>  $document  an unsaved configuration, as typed
     *
     * @throws InvalidPresetConfiguration
     */
    public function forDocument(array $document): PresetPreview
    {
        $configuration = $this->parser->parse($document);
        $this->termChecker->assertKnown($configuration);

        return $this->forConfiguration($configuration);
    }

    public function forVersion(string $versionId): PresetPreview
    {
        $version = $this->presets->findVersion($versionId) ?? throw new LogicException("Unknown preset version {$versionId}.");

        return $this->forConfiguration($version->configuration);
    }

    public function forConfiguration(PresetConfiguration $configuration): PresetPreview
    {
        $at = $this->clock->now()->toDateTimeImmutable();
        $weekAgo = $at->modify('-'.self::ALERT_WINDOW_DAYS.' days');

        $evaluated = 0;
        $eligible = 0;
        $alertEligible = 0;
        $alertsLastWeek = 0;
        $reasons = [];
        $included = [];
        $excluded = [];

        foreach ($this->snapshots->currentFactsChunks(self::CHUNK_SIZE) as $chunk) {
            foreach ($chunk as $facts) {
                $evaluated++;
                $result = $this->evaluator->evaluate($configuration, ($this->buildInput)($facts), $at);
                $sample = new PreviewSample($facts->listingId, $facts->title, $facts->employerName, $facts->sourceCode, $facts->firstSeenAt, $result);

                if ($result->eligible) {
                    $eligible++;
                    $included = $this->keepBest($included, $sample);

                    if ($result->score >= $configuration->notificationThreshold) {
                        $alertEligible++;
                        $alertsLastWeek += $facts->firstSeenAt >= $weekAgo ? 1 : 0;
                    }

                    continue;
                }

                foreach (array_unique(array_map(static fn ($reason): string => $reason->code->value, $result->hardFailures())) as $code) {
                    $reasons[$code] = ($reasons[$code] ?? 0) + 1;
                }

                $excluded = $this->keepBest($excluded, $sample);
            }
        }

        arsort($reasons);
        $mostCommonFirst = [];

        foreach (array_keys($reasons) as $code) {
            $mostCommonFirst[$code] = $reasons[$code];
        }

        return new PresetPreview(
            configuration: $configuration,
            evaluatedAt: $at,
            evaluatedCount: $evaluated,
            eligibleCount: $eligible,
            excludedCount: $evaluated - $eligible,
            alertEligibleCount: $alertEligible,
            alertsLastSevenDays: $alertsLastWeek,
            exclusionsByReason: $mostCommonFirst,
            includedSamples: $included,
            excludedSamples: $excluded,
        );
    }

    /**
     * Keeps the highest scores, then the smaller listing id, so the same stock
     * always previews the same samples.
     *
     * @param  list<PreviewSample>  $kept
     * @return list<PreviewSample>
     */
    private function keepBest(array $kept, PreviewSample $candidate): array
    {
        $kept[] = $candidate;
        usort($kept, static fn (PreviewSample $a, PreviewSample $b): int => [$b->result->score, $a->listingId] <=> [$a->result->score, $b->listingId]);

        return array_slice($kept, 0, self::SAMPLE_SIZE);
    }
}
