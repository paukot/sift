<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\CommittedListing;
use App\Modules\Ingestion\Application\Data\RawArtifactInput;
use App\Modules\Listings\Application\ContentHasher;
use App\Modules\Listings\Application\Data\ContentProvenance;
use App\Modules\Listings\Application\Data\ContentVersions;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Taxonomy\Application\Contracts\NormalizesListingFacets;
use App\Modules\Taxonomy\Application\Data\NormalizedFacets;
use App\Modules\Taxonomy\Application\Data\NormalizedLocation;
use App\Modules\Taxonomy\Application\Data\NormalizedTechnology;
use App\Modules\Taxonomy\Application\Data\RawListingFacets;
use App\Modules\Taxonomy\Domain\MatchContext;
use App\Shared\Clock\Clock;

/**
 * Turns one validated ListingCandidate into a canonical observation (docs/04,
 * section 4.4). This is the only place that maps between the Sources, Taxonomy
 * and Listings modules, which do not import each other.
 *
 * Steps:
 * 1. The raw labels go through the Taxonomy facet normalizer (pure).
 * 2. The description is kept only when the effective policy allows storing it;
 *    otherwise only its hash survives, so a description change is still
 *    detected without storing text.
 * 3. The candidate, the facets, the policy version and the provenance are
 *    mapped into the Listings module's own ObservedListing and context.
 * 4. RecordListingObservation writes the observation, and a snapshot when the
 *    normalized content changed, in one transaction.
 *
 * Nothing is swallowed here: InvalidDomainData and ListingIdentityConflict
 * reach the caller, who decides how to record them (quarantine arrives later;
 * today they are recorded as run errors). The raw body of the acquired
 * listing is never read.
 */
final readonly class CommitListing
{
    public function __construct(
        private NormalizesListingFacets $facets,
        private RecordListingObservation $record,
        private ContentHasher $hasher,
        private StoreRawArtifact $storeRaw,
        private QuarantinedRecordRepository $quarantine,
        private Clock $clock,
    ) {}

    /**
     * @throws ListingIdentityConflict When the canonical URL belongs to another listing of the source.
     */
    public function __invoke(
        SourceIdentity $source,
        SourcePolicy $policy,
        string $runId,
        ListingCandidate $candidate,
        AcquiredListing $acquired,
        ObservationKind $kind = ObservationKind::Discovery,
    ): CommittedListing {
        $facets = $this->facets->normalize(new RawListingFacets(
            sourceCode: $source->code,
            title: $candidate->title,
            boardCategory: $candidate->categoryLabel,
            seniorityLabels: $candidate->seniorityLabels,
            workModeLabels: $candidate->workModeLabels,
            contractLabels: $candidate->contractLabels,
            technologyLabels: $candidate->technologies,
            locationTexts: $candidate->locationTexts,
        ));

        $observedAt = $this->clock->now()->toDateTimeImmutable();
        $rawRecordId = ($this->storeRaw)(new RawArtifactInput(
            sourceId: $source->id,
            sourceCode: $source->code,
            runId: $runId,
            externalId: $candidate->externalId,
            url: $acquired->provenance->canonicalUrl,
            rawBody: $acquired->rawBody,
            httpStatus: $acquired->httpStatus,
            contentType: $acquired->contentType,
            retrievedAt: $acquired->provenance->acquiredAt,
        ), $policy);

        $recorded = ($this->record)(
            $this->observed($source, $policy, $candidate, $facets, $rawRecordId, $kind),
            new ObservationContext(
                runId: $runId,
                kind: $kind,
                observedAt: $observedAt,
                httpStatus: $acquired->httpStatus,
                listFingerprint: $kind === ObservationKind::Detail ? $this->listFingerprint($acquired) : null,
            ),
        );

        if (! $recorded->replayed) {
            $this->quarantine->resolveForListing($source->id, $candidate->externalId, $runId, $observedAt);
        }

        return new CommittedListing(
            listingId: $recorded->listingId,
            outcome: $recorded->outcome,
            snapshotCreated: $recorded->snapshotCreated,
            reactivated: $recorded->reactivated,
            replayed: $recorded->replayed,
        );
    }

    private function observed(SourceIdentity $source, SourcePolicy $policy, ListingCandidate $candidate, NormalizedFacets $facets, ?string $rawRecordId, ObservationKind $kind): ObservedListing
    {
        $keepsDescription = $policy->terms->permissions->storeDescription;
        // A field the policy refuses is dropped here, whatever the adapter read.
        $forbids = $policy->terms->permissions->forbidsMetadata(...);
        $description = $keepsDescription ? $candidate->description : null;
        $descriptionHash = $candidate->descriptionHash
            ?? ($candidate->description === null ? null : $this->hasher->descriptionHash($candidate->description));

        return new ObservedListing(
            sourceId: $source->id,
            externalId: $candidate->externalId,
            canonicalUrl: $candidate->canonicalUrl,
            title: $candidate->title,
            normalizedTitle: $facets->normalizedTitle,
            versions: new ContentVersions(
                adapterVersion: $candidate->provenance->adapterVersion,
                parserVersion: $candidate->provenance->adapterVersion,
                normalizerVersion: $facets->normalizerVersion,
                dictionaryVersion: $facets->dictionaryVersion,
                policyVersion: $policy->version,
            ),
            employerName: $forbids('employer') ? null : $candidate->companyName,
            roleCode: $facets->role?->code,
            seniorityCode: $facets->seniority?->code,
            seniorityCodes: $facets->seniorityCodes(),
            workMode: $facets->workMode === null ? null : ListingWorkMode::from($facets->workMode->value),
            workModes: array_map(static fn ($mode): ListingWorkMode => ListingWorkMode::from($mode->value), $facets->workModes),
            officeDaysPerWeek: $candidate->officeDaysPerWeek,
            locations: $forbids('location') ? [] : array_map($this->location(...), $facets->locations),
            contractCodes: $facets->contractCodes(),
            technologies: $forbids('technologies') ? [] : array_map(fn (NormalizedTechnology $technology): ObservedTechnology => $this->technology($technology, $facets, $candidate), $facets->technologies),
            languageCodes: $this->languageCodes($candidate->languageLabels),
            salaries: $forbids('salary') ? [] : array_map(fn (SalaryOffer $offer): ObservedSalary => $this->salary($source->code, $offer), $candidate->salaries),
            publishedAt: $forbids('published_at') ? null : $candidate->publishedAt,
            expiresAt: $candidate->expiresAt,
            description: $description,
            descriptionHash: $descriptionHash,
            sourceAttributes: array_diff_key($this->sourceAttributes($candidate), $forbids('location') ? ['location_texts' => true] : []),
            fieldConfidence: $facets->confidence,
            warnings: $this->warnings($facets, $candidate, $kind === ObservationKind::Detail && $keepsDescription && $description === null),
            provenance: new ContentProvenance($candidate->provenance->canonicalUrl, $candidate->provenance->acquiredAt),
            rawRecordId: $rawRecordId,
        );
    }

    /**
     * The snapshot's data gaps, each as {code, field, detail}: the normalizer's
     * warnings keep the label that failed, an adapter warning has no detail.
     * `description_missing` marks a detail page read with no description
     * although the policy would have kept one.
     *
     * @return list<array{code: string, field: ?string, detail: ?string}>
     */
    private function warnings(NormalizedFacets $facets, ListingCandidate $candidate, bool $descriptionMissing): array
    {
        $warnings = [];

        foreach ($facets->warnings as $warning) {
            $warnings[] = ['code' => $warning->code, 'field' => $warning->field, 'detail' => $warning->detail === '' ? null : $warning->detail];
        }

        foreach ($candidate->warnings as $code) {
            $warnings[] = ['code' => $code, 'field' => null, 'detail' => null];
        }

        if ($descriptionMissing) {
            $warnings[] = ['code' => 'description_missing', 'field' => 'description', 'detail' => null];
        }

        $unique = [];

        foreach ($warnings as $warning) {
            $unique[$warning['code']."\0".$warning['field']."\0".$warning['detail']] = $warning;
        }

        return array_values($unique);
    }

    /**
     * The list-page fingerprint the adapter put into the reference hints
     * (`list_fingerprint`), if any.
     */
    private function listFingerprint(AcquiredListing $acquired): ?string
    {
        $fingerprint = $acquired->reference->hints['list_fingerprint'] ?? null;

        return is_string($fingerprint) && preg_match('/^[0-9a-f]{64}$/', $fingerprint) === 1 ? $fingerprint : null;
    }

    private function location(NormalizedLocation $location): ObservedLocation
    {
        return new ObservedLocation(
            kind: $location->kind->value,
            rawText: $location->rawText,
            termCode: $location->term?->code,
            country: $location->country,
            isRemote: $location->isRemote,
        );
    }

    /**
     * The requirement is the strongest level the board states for any raw
     * label that maps to the term (`ListingCandidate::$technologyRequirements`).
     * A label the board does not classify, and any term read from the title,
     * counts as `mentioned`.
     */
    private function technology(NormalizedTechnology $technology, NormalizedFacets $facets, ListingCandidate $candidate): ObservedTechnology
    {
        $evidence = [];
        $requirement = null;

        foreach ($facets->evidence[NormalizedFacets::FIELD_TECHNOLOGY] ?? [] as $item) {
            if ($item->termCode !== $technology->term->code) {
                continue;
            }

            if ($item->rawLabel === $technology->rawLabel) {
                $evidence[] = $item->toArray();
            }

            $level = $item->sourceField === MatchContext::TechnologyField->value
                ? TermRequirement::tryFrom($candidate->technologyRequirements[$item->rawLabel] ?? '') ?? TermRequirement::Mentioned
                : TermRequirement::Mentioned;

            if ($requirement === null || $level->strength() > $requirement->strength()) {
                $requirement = $level;
            }
        }

        return new ObservedTechnology(
            code: $technology->term->code,
            rawLabel: $technology->rawLabel,
            confidence: $technology->confidence,
            sourceField: $technology->sourceField,
            requirement: $requirement ?? TermRequirement::Mentioned,
            evidence: $evidence === [] ? [] : ['matches' => $evidence],
        );
    }

    /**
     * The contract of a salary range is resolved with the same pure normalizer
     * as the listing's own contracts, and only when the label maps to exactly
     * one canonical contract; otherwise the board's label is kept.
     */
    private function salary(string $sourceCode, SalaryOffer $offer): ObservedSalary
    {
        $contractCode = null;

        if ($offer->contractLabel !== null) {
            $codes = $this->facets->normalize(new RawListingFacets(
                sourceCode: $sourceCode,
                title: $offer->contractLabel,
                contractLabels: [$offer->contractLabel],
            ))->contractCodes();

            $contractCode = count($codes) === 1 ? $codes[0] : null;
        }

        return new ObservedSalary(
            minMinor: $offer->minMinor,
            maxMinor: $offer->maxMinor,
            currency: $offer->currency,
            period: SalaryPeriod::from($offer->period),
            taxBasis: TaxBasis::from($offer->taxBasis),
            isExplicit: $offer->explicit,
            contractCode: $contractCode,
            contractLabel: $offer->contractLabel,
        );
    }

    /**
     * Human languages have no dictionary yet, so a trimmed lowercase label is
     * the code; duplicates collapse.
     *
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function languageCodes(array $labels): array
    {
        return array_values(array_unique(array_map(static fn (string $label): string => mb_strtolower(trim($label)), $labels)));
    }

    /**
     * Board-specific context that never takes part in the content hash: the
     * raw labels the facets were read from, for later audits and re-mapping.
     *
     * @return array<string, mixed>
     */
    private function sourceAttributes(ListingCandidate $candidate): array
    {
        return array_filter([
            'category_label' => $candidate->categoryLabel,
            'seniority_labels' => $candidate->seniorityLabels,
            'work_mode_labels' => $candidate->workModeLabels,
            'contract_labels' => $candidate->contractLabels,
            'location_texts' => $candidate->locationTexts,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
