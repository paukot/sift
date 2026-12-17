<?php

namespace App\Modules\Sources\Infrastructure\Adapters\TheProtocol;

/**
 * Structured representation of a parsed the:protocol public offer detail page.
 * Holds the metadata, the plain-text description and its digest.
 */
final readonly class ParsedOfferDetail
{
    /**
     * @param  list<string>  $employmentTypes
     * @param  list<array{city: ?string, country: ?string}>  $jsonLdLocations
     * @param  list<array<string, mixed>>  $jsonLdSalaries
     * @param  list<string>  $positionLevelIds
     * @param  list<string>  $workModes
     * @param  list<array<string, mixed>>  $contracts
     * @param  list<array{city: ?string, country: ?string}>  $workplaces
     * @param  list<string>  $expectedTechnologies
     * @param  list<string>  $optionalTechnologies
     */
    public function __construct(
        public string $title,
        public string $companyName,
        public ?string $datePosted,
        public ?string $validThrough,
        public array $employmentTypes,
        public array $jsonLdLocations,
        public array $jsonLdSalaries,
        public ?string $descriptionHash,
        public array $positionLevelIds,
        public array $workModes,
        public array $contracts,
        public array $workplaces,
        public array $expectedTechnologies,
        public array $optionalTechnologies,
        public bool $hasNextData,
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
            'date_posted' => $this->datePosted,
            'valid_through' => $this->validThrough,
            'employment_types' => $this->employmentTypes,
            'json_ld_locations' => $this->jsonLdLocations,
            'json_ld_salaries' => $this->jsonLdSalaries,
            'description_hash' => $this->descriptionHash,
            'position_level_ids' => $this->positionLevelIds,
            'work_modes' => $this->workModes,
            'contracts' => $this->contracts,
            'workplaces' => $this->workplaces,
            'expected_technologies' => $this->expectedTechnologies,
            'optional_technologies' => $this->optionalTechnologies,
            'has_next_data' => $this->hasNextData,
            'description' => $this->description,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: self::stringValue($data['title'] ?? null) ?? '',
            companyName: self::stringValue($data['company_name'] ?? null) ?? '',
            datePosted: self::stringValue($data['date_posted'] ?? null),
            validThrough: self::stringValue($data['valid_through'] ?? null),
            employmentTypes: self::stringList($data['employment_types'] ?? null),
            jsonLdLocations: self::locationList($data['json_ld_locations'] ?? null),
            jsonLdSalaries: self::arrayList($data['json_ld_salaries'] ?? null),
            descriptionHash: self::stringValue($data['description_hash'] ?? null),
            positionLevelIds: self::stringList($data['position_level_ids'] ?? null),
            workModes: self::stringList($data['work_modes'] ?? null),
            contracts: self::arrayList($data['contracts'] ?? null),
            workplaces: self::locationList($data['workplaces'] ?? null),
            expectedTechnologies: self::stringList($data['expected_technologies'] ?? null),
            optionalTechnologies: self::stringList($data['optional_technologies'] ?? null),
            hasNextData: (bool) ($data['has_next_data'] ?? false),
            description: is_string($data['description'] ?? null) ? $data['description'] : null,
        );
    }

    private static function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $items[] = trim($item);
            }
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function arrayList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @return list<array{city: ?string, country: ?string}>
     */
    private static function locationList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (! is_array($item)) {
                continue;
            }

            $city = self::stringValue($item['city'] ?? null);
            $country = self::stringValue($item['country'] ?? null);

            if ($city === null && $country === null) {
                continue;
            }

            $items[] = [
                'city' => $city,
                'country' => $country,
            ];
        }

        return $items;
    }
}
