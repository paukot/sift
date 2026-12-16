<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

/**
 * One grouped job entry extracted from Pracuj.pl `__NEXT_DATA__` `groupedOffers`.
 */
final readonly class ParsedOfferRow
{
    /**
     * @param  list<string>  $workplaces
     * @param  list<string>  $workModes
     * @param  list<string>  $positionLevels
     * @param  list<string>  $contractTypes
     * @param  list<string>  $technologies
     */
    public function __construct(
        public string $externalId,
        public string $groupId,
        public string $canonicalUrl,
        public string $jobTitle,
        public string $companyName,
        public array $workplaces,
        public array $workModes,
        public array $positionLevels,
        public array $contractTypes,
        public ?string $salaryDisplayText,
        public array $technologies,
        public ?string $publishedAt,
        public ?string $expiresAt,
        public ?string $keyword = null,
        public bool $listTruncated = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toHints(): array
    {
        return [
            'group_id' => $this->groupId,
            'canonical_url' => $this->canonicalUrl,
            'job_title' => $this->jobTitle,
            'company_name' => $this->companyName,
            'workplaces' => $this->workplaces,
            'work_modes' => $this->workModes,
            'position_levels' => $this->positionLevels,
            'contract_types' => $this->contractTypes,
            'salary_display_text' => $this->salaryDisplayText,
            'technologies' => $this->technologies,
            'published_at' => $this->publishedAt,
            'expires_at' => $this->expiresAt,
            'keyword' => $this->keyword,
            'list_truncated' => $this->listTruncated,
        ];
    }

    /**
     * @param  array<string, mixed>  $hints
     */
    public static function fromHints(string $externalId, array $hints): self
    {
        return new self(
            externalId: $externalId,
            groupId: is_string($hints['group_id'] ?? null) ? $hints['group_id'] : '',
            canonicalUrl: is_string($hints['canonical_url'] ?? null) ? $hints['canonical_url'] : '',
            jobTitle: is_string($hints['job_title'] ?? null) ? $hints['job_title'] : '',
            companyName: is_string($hints['company_name'] ?? null) ? $hints['company_name'] : '',
            workplaces: self::stringList($hints['workplaces'] ?? []),
            workModes: self::stringList($hints['work_modes'] ?? []),
            positionLevels: self::stringList($hints['position_levels'] ?? []),
            contractTypes: self::stringList($hints['contract_types'] ?? []),
            salaryDisplayText: is_string($hints['salary_display_text'] ?? null) ? $hints['salary_display_text'] : null,
            technologies: self::stringList($hints['technologies'] ?? []),
            publishedAt: is_string($hints['published_at'] ?? null) ? $hints['published_at'] : null,
            expiresAt: is_string($hints['expires_at'] ?? null) ? $hints['expires_at'] : null,
            keyword: is_string($hints['keyword'] ?? null) ? $hints['keyword'] : null,
            listTruncated: (bool) ($hints['list_truncated'] ?? false),
        );
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            $raw,
            static fn (mixed $item): bool => is_string($item) && trim($item) !== '',
        ));
    }
}
