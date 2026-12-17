<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

/**
 * Raw structural extract of one Just Join IT public offer page (`/job-offer/{slug}`),
 * including the plain-text description and its digest.
 */
final readonly class ParsedOfferPage
{
    /**
     * @param  list<string>  $locationTexts
     * @param  list<string>  $contractLabels
     * @param  list<string>  $employmentTypes
     * @param  list<array{amount: string, subtitle: string}>  $visibleSalaries
     * @param  list<array<string, mixed>>  $jsonLdSalaries
     * @param  list<array{name: string, level: ?string}>  $requiredSkills
     * @param  list<array{name: string, level: ?string}>  $optionalSkills
     * @param  list<array{name: string, level: ?string}>  $languages
     */
    public function __construct(
        public string $title,
        public string $companyName,
        public ?string $categoryLabel,
        public array $locationTexts,
        public ?string $workingTime,
        public array $contractLabels,
        public ?string $seniorityLabel,
        public ?string $workModeLabel,
        public ?string $jobLocationType,
        public array $employmentTypes,
        public array $visibleSalaries,
        public array $jsonLdSalaries,
        public array $requiredSkills,
        public array $optionalSkills,
        public array $languages,
        public ?string $datePosted,
        public ?string $validThrough,
        public ?string $descriptionHash,
        public ?string $description = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'company_name' => $this->companyName,
            'category_label' => $this->categoryLabel,
            'location_texts' => $this->locationTexts,
            'working_time' => $this->workingTime,
            'contract_labels' => $this->contractLabels,
            'seniority_label' => $this->seniorityLabel,
            'work_mode_label' => $this->workModeLabel,
            'job_location_type' => $this->jobLocationType,
            'employment_types' => $this->employmentTypes,
            'visible_salaries' => $this->visibleSalaries,
            'json_ld_salaries' => $this->jsonLdSalaries,
            'required_skills' => $this->requiredSkills,
            'optional_skills' => $this->optionalSkills,
            'languages' => $this->languages,
            'date_posted' => $this->datePosted,
            'valid_through' => $this->validThrough,
            'description_hash' => $this->descriptionHash,
            'description' => $this->description,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: is_string($data['title'] ?? null) ? $data['title'] : '',
            companyName: is_string($data['company_name'] ?? null) ? $data['company_name'] : '',
            categoryLabel: is_string($data['category_label'] ?? null) ? $data['category_label'] : null,
            locationTexts: self::stringList($data['location_texts'] ?? null),
            workingTime: is_string($data['working_time'] ?? null) ? $data['working_time'] : null,
            contractLabels: self::stringList($data['contract_labels'] ?? null),
            seniorityLabel: is_string($data['seniority_label'] ?? null) ? $data['seniority_label'] : null,
            workModeLabel: is_string($data['work_mode_label'] ?? null) ? $data['work_mode_label'] : null,
            jobLocationType: is_string($data['job_location_type'] ?? null) ? $data['job_location_type'] : null,
            employmentTypes: self::stringList($data['employment_types'] ?? null),
            visibleSalaries: self::salaryList($data['visible_salaries'] ?? null),
            jsonLdSalaries: self::assocList($data['json_ld_salaries'] ?? null),
            requiredSkills: self::namedLevelList($data['required_skills'] ?? null),
            optionalSkills: self::namedLevelList($data['optional_skills'] ?? null),
            languages: self::namedLevelList($data['languages'] ?? null),
            datePosted: is_string($data['date_posted'] ?? null) ? $data['date_posted'] : null,
            validThrough: is_string($data['valid_through'] ?? null) ? $data['valid_through'] : null,
            descriptionHash: is_string($data['description_hash'] ?? null) ? $data['description_hash'] : null,
            description: is_string($data['description'] ?? null) ? $data['description'] : null,
        );
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
    }

    /**
     * @return list<array{amount: string, subtitle: string}>
     */
    private static function salaryList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item) && is_string($item['amount'] ?? null) && is_string($item['subtitle'] ?? null)) {
                $items[] = [
                    'amount' => $item['amount'],
                    'subtitle' => $item['subtitle'],
                ];
            }
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function assocList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $row */
                $row = $item;
                $items[] = $row;
            }
        }

        return $items;
    }

    /**
     * @return list<array{name: string, level: ?string}>
     */
    private static function namedLevelList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item) && is_string($item['name'] ?? null)) {
                $items[] = [
                    'name' => $item['name'],
                    'level' => is_string($item['level'] ?? null) ? $item['level'] : null,
                ];
            }
        }

        return $items;
    }
}
