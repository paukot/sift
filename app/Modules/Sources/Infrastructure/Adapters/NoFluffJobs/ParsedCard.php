<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

/**
 * Raw card fields extracted inline from one `<a nfj-postings-item>` element on
 * a No Fluff Jobs list page. Serializes cleanly into `ListingReference::$hints`.
 */
final readonly class ParsedCard
{
    /**
     * @param  list<string>  $technologies
     */
    public function __construct(
        public string $externalId,
        public string $url,
        public string $title,
        public string $company,
        public ?string $contract,
        public ?string $salaryText,
        public ?string $category,
        public array $technologies,
        public ?string $locationText,
        public ?string $workModeMarker,
        public bool $isNew,
        public string $listSlug,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toHints(): array
    {
        return [
            'title' => $this->title,
            'company' => $this->company,
            'contract' => $this->contract,
            'salary_text' => $this->salaryText,
            'category' => $this->category,
            'technologies' => $this->technologies,
            'location_text' => $this->locationText,
            'work_mode_marker' => $this->workModeMarker,
            'is_new' => $this->isNew,
            'list_slug' => $this->listSlug,
        ];
    }

    /**
     * @param  array<string, mixed>  $hints
     */
    public static function fromHints(string $externalId, string $url, array $hints): self
    {
        $rawTechnologies = $hints['technologies'] ?? [];
        $technologies = is_array($rawTechnologies)
            ? array_values(array_filter($rawTechnologies, is_string(...)))
            : [];

        return new self(
            externalId: $externalId,
            url: $url,
            title: is_string($hints['title'] ?? null) ? $hints['title'] : '',
            company: is_string($hints['company'] ?? null) ? $hints['company'] : '',
            contract: is_string($hints['contract'] ?? null) ? $hints['contract'] : null,
            salaryText: is_string($hints['salary_text'] ?? null) ? $hints['salary_text'] : null,
            category: is_string($hints['category'] ?? null) ? $hints['category'] : null,
            technologies: $technologies,
            locationText: is_string($hints['location_text'] ?? null) ? $hints['location_text'] : null,
            workModeMarker: is_string($hints['work_mode_marker'] ?? null) ? $hints['work_mode_marker'] : null,
            isNew: (bool) ($hints['is_new'] ?? false),
            listSlug: is_string($hints['list_slug'] ?? null) ? $hints['list_slug'] : '',
        );
    }
}
