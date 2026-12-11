<?php

namespace App\Modules\Taxonomy\Application;

use App\Modules\Taxonomy\Application\Data\FacetEvidence;
use App\Modules\Taxonomy\Application\Data\NormalizationWarning;
use App\Modules\Taxonomy\Application\Data\NormalizedFacets;

/**
 * Collects the warnings and evidence of one normalization run. Warnings with
 * the same code, field and detail are kept once. Internal to the normalizer.
 *
 * @internal
 */
final class FacetCollector
{
    /**
     * @var array<string, NormalizationWarning>
     */
    private array $warnings = [];

    /**
     * @var array<string, list<FacetEvidence>>
     */
    private array $evidence = [
        NormalizedFacets::FIELD_ROLE => [],
        NormalizedFacets::FIELD_SENIORITY => [],
        NormalizedFacets::FIELD_WORK_MODE => [],
        NormalizedFacets::FIELD_CONTRACT => [],
        NormalizedFacets::FIELD_TECHNOLOGY => [],
        NormalizedFacets::FIELD_LOCATION => [],
    ];

    public function warn(string $code, string $field, string $detail): void
    {
        $this->warnings[$code.'|'.$field.'|'.$detail] = new NormalizationWarning($code, $field, $detail);
    }

    public function evidence(string $field, ScannedMatch $scanned): void
    {
        $this->evidence[$field][] = new FacetEvidence(
            termCode: $scanned->termCode(),
            sourceField: $scanned->context->value,
            rawLabel: $scanned->rawLabel,
            alias: $scanned->match->alias->normalizedAlias,
            matchMode: $scanned->match->alias->mode->value,
            confidence: $scanned->confidence,
        );
    }

    /**
     * @return list<NormalizationWarning>
     */
    public function warnings(): array
    {
        return array_values($this->warnings);
    }

    /**
     * @return array<string, list<FacetEvidence>>
     */
    public function allEvidence(): array
    {
        return $this->evidence;
    }
}
