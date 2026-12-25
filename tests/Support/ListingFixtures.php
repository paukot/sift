<?php

namespace Tests\Support;

use App\Modules\Listings\Application\ContentHasher;
use App\Modules\Listings\Application\Data\ContentVersions;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Application\EmployerNameNormalizer;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Taxonomy\Domain\TextNormalizer;
use DateTimeImmutable;

/**
 * Builds observed listings for Listings tests. Every call returns a complete,
 * valid listing ("Senior PHP Developer" at Acme, B2B salary in PLN); overrides
 * replace single constructor arguments by name.
 */
final class ListingFixtures
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function observed(string $sourceId, array $overrides = []): ObservedListing
    {
        $defaults = [
            'sourceId' => $sourceId,
            'externalId' => 'offer-1',
            'canonicalUrl' => 'https://jobs.example.test/offers/offer-1',
            'title' => 'Senior PHP Developer',
            'normalizedTitle' => mb_strtolower((string) ($overrides['title'] ?? 'Senior PHP Developer')),
            'versions' => self::versions(),
            'employerName' => 'Acme Sp. z o.o.',
            'roleCode' => 'backend',
            'seniorityCode' => 'senior',
            'workMode' => ListingWorkMode::Hybrid,
            'locations' => [new ObservedLocation('city', 'Warszawa', 'warszawa', 'PL', false)],
            'contractCodes' => ['b2b'],
            'technologies' => [
                new ObservedTechnology('php', 'PHP', 95),
                new ObservedTechnology('laravel', 'Laravel', 90),
            ],
            'languageCodes' => [],
            'salaries' => [new ObservedSalary(2_000_000, 2_800_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B')],
            'publishedAt' => new DateTimeImmutable('2026-12-10 08:00:00+00:00'),
            'expiresAt' => null,
            'description' => null,
            'descriptionHash' => null,
            'sourceAttributes' => ['board_id' => 'x'],
            'fieldConfidence' => ['role' => 90, 'seniority' => 90],
            'warnings' => [],
            'provenance' => null,
        ];

        /** @var array<string, mixed> $arguments */
        $arguments = [...$defaults, ...$overrides];

        return new ObservedListing(...$arguments);
    }

    public static function versions(string $parser = 'parser-1', string $adapter = 'adapter-1'): ContentVersions
    {
        return new ContentVersions($adapter, $parser, 'facets-1', 'core-1', 1);
    }

    public static function hasher(): ContentHasher
    {
        return new ContentHasher(new EmployerNameNormalizer(new TextNormalizer));
    }
}
