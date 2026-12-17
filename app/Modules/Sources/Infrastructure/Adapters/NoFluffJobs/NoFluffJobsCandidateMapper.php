<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\DescriptionText;
use App\Modules\Sources\Infrastructure\Parsing\JsonValues;
use App\Modules\Sources\Infrastructure\Parsing\SkillRequirements;
use DateTimeImmutable;
use Throwable;

/**
 * Converts the No Fluff Jobs card hints, with the offer page's fields under
 * `detail` (PostingDetailParser), into a validated ListingCandidate. Each
 * facet comes from the offer page when it has it and from the card
 * otherwise; the card-only warnings (`seniority_not_in_title`,
 * `work_mode_unspecified`) are raised only when neither says anything.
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
        $detail = is_array($listing->data['detail'] ?? null) ? $listing->data['detail'] : [];

        $warnings = [];
        $cardContracts = $card->contract === null || trim($card->contract) === '' ? [] : [trim($card->contract)];
        $contractLabels = JsonValues::nonBlankStrings($detail['contract_labels'] ?? null) ?: $cardContracts;
        $salaries = $this->detailSalaries($detail['salaries'] ?? null);

        if ($salaries === []) {
            $parsedSalary = $this->salaryParser->parse($card->salaryText);

            if ($parsedSalary !== null) {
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
        }

        if ($salaries === []) {
            $warnings[] = 'salary_missing';
        }

        $locationTexts = JsonValues::nonBlankStrings($detail['location_texts'] ?? null);

        if ($locationTexts === [] && $card->locationText !== null && trim($card->locationText) !== '') {
            $locationTexts = [trim($card->locationText)];
        }

        $workModeLabels = JsonValues::nonBlankStrings($detail['work_mode_labels'] ?? null)
            ?: ($card->workModeMarker === null ? [] : [$card->workModeMarker]);

        if ($workModeLabels === []) {
            $warnings[] = 'work_mode_unspecified';
        }

        $seniorityLabels = JsonValues::nonBlankStrings($detail['seniority_labels'] ?? null);

        if ($seniorityLabels === [] && ! $this->hasSeniorityCueInTitle($card->title)) {
            $warnings[] = 'seniority_not_in_title';
        }

        $title = is_string($detail['title'] ?? null) ? $detail['title'] : trim($card->title);
        $company = is_string($detail['company'] ?? null) ? $detail['company'] : trim($card->company);
        $description = is_string($detail['description'] ?? null) ? $detail['description'] : null;
        $detailTechnologies = JsonValues::nonBlankStrings($detail['technologies'] ?? null);
        $technologies = $detailTechnologies ?: $card->technologies;
        // Only the posting page says what is a must and what is nice to have;
        // the card's tags stay `mentioned`.
        $technologyRequirements = $detailTechnologies === [] ? [] : SkillRequirements::forLabels(
            $technologies,
            JsonValues::nonBlankStrings($detail['required_technologies'] ?? null),
            JsonValues::nonBlankStrings($detail['optional_technologies'] ?? null),
        );
        $publishedAt = $this->date($detail['published_at'] ?? null);
        $expiresAt = $this->date($detail['expires_at'] ?? null);

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $card->externalId,
            canonicalUrl: $listing->provenance->canonicalUrl,
            title: $title,
            companyName: $company,
            provenance: $listing->provenance,
            locationTexts: $locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            categoryLabel: is_string($detail['category'] ?? null) ? $detail['category'] : $card->category,
            salaries: $salaries,
            technologies: $technologies,
            languageLabels: [],
            publishedAt: $publishedAt,
            expiresAt: $publishedAt !== null && $expiresAt !== null && $expiresAt < $publishedAt ? null : $expiresAt,
            description: $context->mayKeepDescription ? $description : null,
            descriptionHash: DescriptionText::hash($description),
            warnings: $warnings,
            technologyRequirements: $technologyRequirements,
            officeDaysPerWeek: is_int($detail['office_days_per_week'] ?? null) ? $detail['office_days_per_week'] : null,
        );
    }

    /**
     * @return list<SalaryOffer>
     */
    private function detailSalaries(mixed $raw): array
    {
        $salaries = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['contract'] ?? null) || ! is_string($entry['currency'] ?? null) || ! is_string($entry['period'] ?? null)) {
                continue;
            }

            $min = $this->minor($entry['min'] ?? null);
            $max = $this->minor($entry['max'] ?? null);

            if (($min === null && $max === null) || ($min !== null && $max !== null && $min > $max)) {
                continue;
            }

            $salaries[] = new SalaryOffer(
                minMinor: $min,
                maxMinor: $max,
                currency: $entry['currency'],
                period: $entry['period'],
                taxBasis: $this->inferredTaxBasis($entry['contract']),
                explicit: true,
                contractLabel: $entry['contract'],
            );
        }

        return $salaries;
    }

    private function minor(mixed $amount): ?int
    {
        return is_int($amount) || is_float($amount) ? (int) round($amount * 100) : null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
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
