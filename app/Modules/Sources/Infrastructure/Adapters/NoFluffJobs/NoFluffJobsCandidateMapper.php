<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;

/**
 * Converts inline No Fluff Jobs list-card data into a validated
 * ListingCandidate without touching detail pages or transfer state JSON.
 */
final readonly class NoFluffJobsCandidateMapper
{
    public function __construct(private SalaryTextParser $salaryParser) {}

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $card = ParsedCard::fromHints(
            $listing->reference->externalId,
            $listing->reference->url,
            $listing->data,
        );

        $warnings = [];
        $contractLabels = $card->contract === null || trim($card->contract) === '' ? [] : [trim($card->contract)];

        $parsedSalary = $this->salaryParser->parse($card->salaryText);
        $salaries = [];

        if ($parsedSalary === null) {
            $warnings[] = 'salary_missing';
        } else {
            $salaries[] = new SalaryOffer(
                minMinor: $parsedSalary->minMinor,
                maxMinor: $parsedSalary->maxMinor,
                currency: $parsedSalary->currency,
                period: $parsedSalary->period,
                taxBasis: $this->inferredTaxBasis($card->contract),
                explicit: false,
                contractLabel: $card->contract,
            );
        }

        $locationTexts = $card->locationText === null || trim($card->locationText) === ''
            ? []
            : [trim($card->locationText)];

        $workModeLabels = $card->workModeMarker === null ? [] : [$card->workModeMarker];

        if ($workModeLabels === []) {
            $warnings[] = 'work_mode_unspecified';
        }

        if (! $this->hasSeniorityCueInTitle($card->title)) {
            $warnings[] = 'seniority_not_in_title';
        }

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $card->externalId,
            canonicalUrl: $listing->provenance->canonicalUrl,
            title: trim($card->title),
            companyName: trim($card->company),
            provenance: $listing->provenance,
            locationTexts: $locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: [],
            contractLabels: $contractLabels,
            categoryLabel: $card->category,
            salaries: $salaries,
            technologies: $card->technologies,
            languageLabels: [],
            publishedAt: null,
            expiresAt: null,
            description: null,
            descriptionHash: null,
            warnings: $warnings,
        );
    }

    private function inferredTaxBasis(?string $contract): string
    {
        if ($contract === null) {
            return 'unspecified';
        }

        $lower = mb_strtolower($contract);

        if (str_contains($lower, 'b2b')) {
            return 'net';
        }

        if (str_contains($lower, 'uop')
            || str_contains($lower, 'umowa o prac')
            || str_contains($lower, 'employment')
            || str_contains($lower, 'permanent')) {
            return 'gross';
        }

        return 'unspecified';
    }

    private function hasSeniorityCueInTitle(string $title): bool
    {
        $pattern = '/\b(?:intern|trainee|internship|stażysta|stazysta|praktykant|junior|młodszy|mlodszy|mid|middle|regular|regularny|intermediate|senior|starszy|lead|leader|lider|expert|principal|ekspert)\b/iu';

        return preg_match($pattern, $title) === 1;
    }
}
