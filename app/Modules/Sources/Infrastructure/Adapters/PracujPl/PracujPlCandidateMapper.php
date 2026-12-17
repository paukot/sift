<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\DescriptionText;
use App\Modules\Sources\Infrastructure\Parsing\JsonValues;
use App\Modules\Sources\Infrastructure\Parsing\SkillRequirements;
use DateTimeImmutable;
use Throwable;

/**
 * Converts the Pracuj.pl list hints, overlaid with the offer page's fields
 * (`ParsedOfferRow` keys plus `description`), into a validated
 * `ListingCandidate`. The description is kept only when the policy allows it.
 */
final readonly class PracujPlCandidateMapper
{
    private const SOURCE_CODE = 'pracuj_pl';

    public function __construct(private SalaryTextParser $salaryParser) {}

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $row = ParsedOfferRow::fromHints($listing->reference->externalId, $listing->data);

        if ($row->externalId === '' || str_starts_with($row->externalId, 'invalid-id-')) {
            throw new InvalidDomainData('The Pracuj.pl offer has no valid external id.', self::SOURCE_CODE, 'external_id_missing');
        }

        if ($row->canonicalUrl === '') {
            throw new InvalidDomainData('The Pracuj.pl offer has no canonical URL.', self::SOURCE_CODE, 'url_invalid');
        }

        $warnings = [];

        if ($row->listTruncated) {
            $warnings[] = 'list_page_truncated';
        }

        $contractLabels = $this->mapContracts($row->contractTypes);
        $workModeLabels = $this->mapWorkModes($row->workModes, $warnings);
        $seniorityLabels = $this->mapSeniorities($row->positionLevels, $warnings);

        $contractForSalary = count($contractLabels) === 1 ? $contractLabels[0] : null;
        $salary = $this->salaryParser->parse($row->salaryDisplayText, $contractForSalary);
        $salaries = $salary === null ? [] : [$salary];

        if ($salary === null) {
            $warnings[] = $row->salaryDisplayText === null ? 'salary_missing' : 'salary_unparseable';
        }

        $publishedAt = $this->parseDate($row->publishedAt, 'published_at_invalid', $warnings);
        $expiresAt = $this->parseDate($row->expiresAt, 'expires_at_invalid', $warnings);

        if ($publishedAt !== null && $expiresAt !== null && $expiresAt < $publishedAt) {
            $expiresAt = null;
            $warnings[] = 'expires_at_before_published_at';
        }

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $row->externalId,
            canonicalUrl: $row->canonicalUrl,
            title: $row->jobTitle,
            companyName: $row->companyName,
            provenance: $listing->provenance,
            locationTexts: $row->workplaces,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            categoryLabel: null,
            salaries: $salaries,
            technologies: $row->technologies,
            languageLabels: [],
            publishedAt: $publishedAt,
            expiresAt: $expiresAt,
            description: $context->mayKeepDescription ? $this->description($listing->data) : null,
            descriptionHash: DescriptionText::hash($this->description($listing->data)),
            warnings: $warnings,
            technologyRequirements: SkillRequirements::forLabels(
                $row->technologies,
                JsonValues::nonBlankStrings($listing->data['required_technologies'] ?? null),
                JsonValues::nonBlankStrings($listing->data['optional_technologies'] ?? null),
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function description(array $data): ?string
    {
        $description = $data['description'] ?? null;

        return is_string($description) && trim($description) !== '' ? $description : null;
    }

    /**
     * @param  list<string>  $rawContracts
     * @return list<string>
     */
    private function mapContracts(array $rawContracts): array
    {
        $mapped = [];

        foreach ($rawContracts as $label) {
            $lower = mb_strtolower(trim($label));

            $canonical = match (true) {
                str_contains($lower, 'b2b') => 'B2B',
                str_contains($lower, 'o pracę') || str_contains($lower, 'o prace') || str_contains($lower, 'employment') => 'Employment',
                str_contains($lower, 'zlecenie')
                    || str_contains($lower, 'dzieło')
                    || str_contains($lower, 'dzielo')
                    || str_contains($lower, 'staż')
                    || str_contains($lower, 'staz')
                    || str_contains($lower, 'praktyk')
                    || str_contains($lower, 'other') => 'Other',
                default => trim($label),
            };

            if ($canonical !== '' && ! in_array($canonical, $mapped, true)) {
                $mapped[] = $canonical;
            }
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $rawWorkModes
     * @param  list<string>  $warnings
     * @return list<string>
     */
    private function mapWorkModes(array $rawWorkModes, array &$warnings): array
    {
        $mapped = [];

        foreach ($rawWorkModes as $label) {
            $lower = mb_strtolower(trim($label));

            $canonical = match (true) {
                str_contains($lower, 'zdaln') || $lower === 'remote' || $lower === 'home office' => 'Remote',
                str_contains($lower, 'hybryd') || $lower === 'hybrid' => 'Hybrid',
                str_contains($lower, 'stacjonar') || str_contains($lower, 'siedzib') || $lower === 'on-site' || $lower === 'onsite' || $lower === 'office' => 'On-site',
                default => null,
            };

            if ($canonical !== null && ! in_array($canonical, $mapped, true)) {
                $mapped[] = $canonical;
            }
        }

        if ($mapped === []) {
            $warnings[] = 'work_mode_unspecified';
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $rawLevels
     * @param  list<string>  $warnings
     * @return list<string>
     */
    private function mapSeniorities(array $rawLevels, array &$warnings): array
    {
        $mapped = [];

        foreach ($rawLevels as $label) {
            $lower = mb_strtolower(trim($label));

            $canonical = match (true) {
                str_contains($lower, 'praktykant') || str_contains($lower, 'stażysta') || str_contains($lower, 'stazysta') || str_contains($lower, 'trainee') || str_contains($lower, 'intern') => 'Intern',
                str_contains($lower, 'senior') || str_contains($lower, 'starszy') => 'Senior',
                str_contains($lower, 'junior') || str_contains($lower, 'młodszy') || str_contains($lower, 'mlodszy') || str_contains($lower, 'asystent') || str_contains($lower, 'assistant') => 'Junior',
                str_contains($lower, 'ekspert') || str_contains($lower, 'expert') => 'Expert',
                str_contains($lower, 'lead') || str_contains($lower, 'kierownik') || str_contains($lower, 'menedżer') || str_contains($lower, 'manager') || str_contains($lower, 'dyrektor') || str_contains($lower, 'director') => 'Lead',
                str_contains($lower, 'mid') || str_contains($lower, 'regular') || str_contains($lower, 'specjalista') || str_contains($lower, 'specialist') => 'Mid',
                default => null,
            };

            if ($canonical !== null && ! in_array($canonical, $mapped, true)) {
                $mapped[] = $canonical;
            }
        }

        if ($mapped === []) {
            $warnings[] = 'seniority_missing';
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $warnings
     */
    private function parseDate(?string $raw, string $warningCode, array &$warnings): ?DateTimeImmutable
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($raw);
        } catch (Throwable) {
            $warnings[] = $warningCode;

            return null;
        }
    }
}
