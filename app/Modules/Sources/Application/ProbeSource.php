<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\ProbeItem;
use App\Modules\Sources\Application\Data\ProbeResult;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Shared\Clock\Clock;

/**
 * Executes a dry-run acquisition probe through the policy-bound client and
 * normalizer without writing anything to listing or ingestion tables.
 */
final readonly class ProbeSource
{
    private const MAX_DISCOVERY_PAGES = 5;

    public function __construct(
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private Clock $clock,
    ) {}

    public function __invoke(string $sourceCode, int $limit = 1, ?string $dumpDir = null): ProbeResult
    {
        $limit = max(1, $limit);
        $policy = ($this->effectivePolicy)($sourceCode);

        if ($policy === null) {
            return new ProbeResult(
                sourceCode: $sourceCode,
                policyVersion: null,
                allowed: false,
                refusalReason: 'no_policy',
                refusalDetail: 'The source does not exist or has no effective policy.',
            );
        }

        $decision = $this->gate->evaluateSource($policy);

        if ($decision->isDenied() && $decision->reason !== null) {
            return new ProbeResult(
                sourceCode: $sourceCode,
                policyVersion: $policy->version,
                allowed: false,
                refusalReason: $decision->reason->value,
                refusalDetail: $decision->detail ?? 'The policy denied access to this source.',
            );
        }

        if (! $this->adapters->has($sourceCode)) {
            return new ProbeResult(
                sourceCode: $sourceCode,
                policyVersion: $policy->version,
                allowed: false,
                refusalReason: 'no_adapter_registered',
                refusalDetail: 'No adapter is registered for this source.',
            );
        }

        $counter = new RequestCounter;
        $adapter = $this->adapters->adapterFor($sourceCode, ['probe' => true], $counter);
        $capabilities = $adapter->capabilities();
        $cursor = DiscoveryCursor::initial();

        $discoveredCount = 0;
        $inScopeReferences = [];
        $failureCategory = null;
        $failureDetail = null;

        try {
            for ($pageNumber = 0; $pageNumber < self::MAX_DISCOVERY_PAGES; $pageNumber++) {
                $page = $adapter->discover($cursor, $policy);
                $discoveredCount += count($page->references);

                foreach ($page->references as $reference) {
                    if ($reference->inScope) {
                        $inScopeReferences[] = $reference;
                    }
                }

                if (count($inScopeReferences) >= $limit || $page->nextCursor === null) {
                    break;
                }

                $cursor = $page->nextCursor;
            }
        } catch (SourceFailure $failure) {
            return new ProbeResult(
                sourceCode: $sourceCode,
                policyVersion: $policy->version,
                allowed: false,
                requests: $counter->count(),
                bytes: $counter->bytes(),
                discoveredCount: $discoveredCount,
                inScopeCount: count($inScopeReferences),
                failureCategory: $failure->category()->value,
                failureDetail: $failure->getMessage(),
            );
        }

        $items = [];
        $targets = array_slice($inScopeReferences, 0, $limit);

        foreach ($targets as $reference) {
            try {
                $acquired = $adapter->fetch($reference, $policy);
                $dumpedTo = $this->dumpBody($sourceCode, $reference, $acquired->rawBody, $dumpDir);

                $candidate = $adapter->normalize($acquired, new NormalizationContext(
                    sourceCode: $sourceCode,
                    policyVersion: $policy->version,
                    parserVersion: $capabilities->adapterVersion,
                    normalizedAt: $this->clock->now()->toDateTimeImmutable(),
                    mayKeepDescription: $policy->terms->permissions->storeDescription,
                ));

                $items[] = new ProbeItem(
                    reference: $reference,
                    candidate: $candidate,
                    dumpedTo: $dumpedTo,
                );
            } catch (ListingUnavailable $unavailable) {
                $items[] = new ProbeItem(
                    reference: $reference,
                    errorCode: 'http_'.$unavailable->httpStatus,
                    errorMessage: $unavailable->getMessage(),
                );
            } catch (AccessBlocked|PolicyBlocked|RateLimited $blocked) {
                $failureCategory = $blocked->category()->value;
                $failureDetail = $blocked->getMessage();

                break;
            } catch (InvalidDomainData|ParseChanged|ResponseRejected $itemFailure) {
                $items[] = new ProbeItem(
                    reference: $reference,
                    errorCode: $itemFailure->reasonCode ?? $itemFailure->category()->value,
                    errorMessage: $itemFailure->getMessage(),
                );
            } catch (SourceFailure $failure) {
                $failureCategory = $failure->category()->value;
                $failureDetail = $failure->getMessage();

                break;
            }
        }

        return new ProbeResult(
            sourceCode: $sourceCode,
            policyVersion: $policy->version,
            allowed: $failureCategory === null,
            requests: $counter->count(),
            bytes: $counter->bytes(),
            discoveredCount: $discoveredCount,
            inScopeCount: count($inScopeReferences),
            items: $items,
            failureCategory: $failureCategory,
            failureDetail: $failureDetail,
        );
    }

    private function dumpBody(string $sourceCode, ListingReference $reference, ?string $rawBody, ?string $dumpDir): ?string
    {
        if ($dumpDir === null || trim($dumpDir) === '' || $rawBody === null) {
            return null;
        }

        $dir = rtrim(trim($dumpDir), '/\\');

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            return null;
        }

        $safeSlug = (string) preg_replace('/[^a-zA-Z0-9._-]+/', '_', $reference->externalId);
        $path = $dir.DIRECTORY_SEPARATOR.$sourceCode.'-'.$safeSlug.'.html';

        if (@file_put_contents($path, $rawBody) === false) {
            return null;
        }

        return $path;
    }
}
