<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

/**
 * The user's own copy of an ad they applied to, as it read when it was kept.
 */
final readonly class KeptAd
{
    /**
     * @param  list<array<string, string|null>>  $locations
     * @param  list<array{contractLabel: string|null, minMinor: int|null, maxMinor: int|null, currency: string, period: string, taxBasis: string, isExplicit: bool}>  $salaries  as published
     * @param  list<array{name: string, requirement: string}>  $skills
     */
    public function __construct(
        public string $userId,
        public string $clusterId,
        public string $sourceName,
        public ?string $url,
        public string $title,
        public ?string $company,
        public ?string $workMode,
        public array $locations,
        public array $salaries,
        public array $skills,
        public ?string $description,
        public DateTimeImmutable $keptAt,
    ) {}

    /**
     * @return array{sourceName: string, url: string|null, title: string, company: string|null, workMode: string|null, locations: list<array<string, string|null>>, salaries: list<array{contractLabel: string|null, minMinor: int|null, maxMinor: int|null, currency: string, period: string, taxBasis: string, isExplicit: bool}>, skills: list<array{name: string, requirement: string}>, description: string|null, keptAt: string}
     */
    public function toArray(): array
    {
        return [
            'sourceName' => $this->sourceName,
            'url' => $this->url,
            'title' => $this->title,
            'company' => $this->company,
            'workMode' => $this->workMode,
            'locations' => $this->locations,
            'salaries' => $this->salaries,
            'skills' => $this->skills,
            'description' => $this->description,
            'keptAt' => $this->keptAt->format(DATE_ATOM),
        ];
    }
}
