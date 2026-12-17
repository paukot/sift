<?php

namespace Tests\Unit\Listings;

use App\Modules\Listings\Application\ContentHasher;
use App\Modules\Listings\Application\Data\ContentProvenance;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRequirement;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\ListingFixtures;

class ContentHasherTest extends TestCase
{
    private ContentHasher $hasher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hasher = ListingFixtures::hasher();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function hashOf(array $overrides = []): string
    {
        return $this->hasher->fingerprint(ListingFixtures::observed('source-1', $overrides))->hash;
    }

    public function test_the_hash_is_a_stable_sha256_with_a_hash_version(): void
    {
        $first = $this->hasher->fingerprint(ListingFixtures::observed('source-1'));
        $second = $this->hasher->fingerprint(ListingFixtures::observed('source-1'));

        $this->assertSame($first->hash, $second->hash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first->hash);
        $this->assertSame('content-3', $first->hashVersion);
        $this->assertSame(ContentHasher::HASH_VERSION, $first->hashVersion);
    }

    public function test_a_parser_or_adapter_version_bump_does_not_change_the_hash(): void
    {
        $this->assertSame(
            $this->hashOf(),
            $this->hashOf(['versions' => ListingFixtures::versions(parser: 'parser-2', adapter: 'adapter-9')]),
        );
    }

    public function test_volatile_fields_do_not_change_the_hash(): void
    {
        $base = $this->hashOf();

        $this->assertSame($base, $this->hashOf([
            'provenance' => new ContentProvenance('https://jobs.example.test/x', new DateTimeImmutable('2030-01-01 00:00:00+00:00')),
            'sourceAttributes' => ['board_id' => 'completely-different', 'views' => 12345],
            'fieldConfidence' => ['role' => 1],
            'warnings' => ['unknown_city'],
            'normalizedTitle' => 'a different derived value',
        ]));
    }

    public function test_the_order_of_lists_does_not_change_the_hash(): void
    {
        $salaryA = new ObservedSalary(2_000_000, 2_800_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b');
        $salaryB = new ObservedSalary(1_500_000, 1_900_000, 'PLN', SalaryPeriod::Month, TaxBasis::Gross, true, 'employment');
        $php = new ObservedTechnology('php', 'PHP');
        $laravel = new ObservedTechnology('laravel', 'Laravel');
        $warsaw = new ObservedLocation('city', 'Warszawa', 'warszawa', 'PL', false);
        $remote = new ObservedLocation('remote', 'Zdalnie', 'remote', null, true);

        $this->assertSame(
            $this->hashOf(['salaries' => [$salaryA, $salaryB], 'technologies' => [$php, $laravel], 'locations' => [$warsaw, $remote], 'contractCodes' => ['b2b', 'employment']]),
            $this->hashOf(['salaries' => [$salaryB, $salaryA], 'technologies' => [$laravel, $php], 'locations' => [$remote, $warsaw], 'contractCodes' => ['employment', 'b2b']]),
        );
    }

    public function test_duplicate_list_entries_collapse(): void
    {
        $php = new ObservedTechnology('php', 'PHP');

        $this->assertSame(
            $this->hashOf(['technologies' => [$php]]),
            $this->hashOf(['technologies' => [$php, new ObservedTechnology('php', 'PHP 8', 70)]]),
        );
    }

    public function test_non_breaking_spaces_and_extra_whitespace_do_not_change_the_hash(): void
    {
        $this->assertSame(
            $this->hashOf(['title' => 'Senior PHP Developer']),
            $this->hashOf(['title' => "  Senior\u{00A0}PHP \t Developer\n"]),
        );
    }

    public function test_zero_width_characters_are_ignored(): void
    {
        $this->assertSame(
            $this->hashOf(['title' => 'Senior PHP Developer']),
            $this->hashOf(['title' => "Senior PHP Deve\u{200B}loper"]),
        );
    }

    public function test_unicode_normalization_form_does_not_change_the_hash(): void
    {
        if (! class_exists(\Normalizer::class)) {
            $this->markTestSkipped('ext-intl is not available.');
        }

        $composed = "Programista \u{0141}\u{00F3}dzki";
        $decomposed = "Programista \u{0141}o\u{0301}dzki";

        $this->assertSame($this->hashOf(['title' => $composed]), $this->hashOf(['title' => $decomposed]));
    }

    public function test_the_employer_enters_the_hash_by_its_normalized_name(): void
    {
        $this->assertSame(
            $this->hashOf(['employerName' => 'Zażółć S.A.']),
            $this->hashOf(['employerName' => '  ZAZOLC   s.a. ']),
        );
    }

    public function test_a_salary_without_a_contract_code_hashes_its_label_after_whitespace_folding(): void
    {
        $label = fn (string $text): array => ['salaries' => [new ObservedSalary(1, 2, 'PLN', contractLabel: $text)]];

        $this->assertSame($this->hashOf($label('Umowa  zlecenie')), $this->hashOf($label("Umowa\u{00A0}zlecenie")));
        $this->assertNotSame($this->hashOf($label('Umowa zlecenie')), $this->hashOf($label('Umowa o pracę')));
    }

    public function test_the_description_takes_part_only_through_its_hash(): void
    {
        $text = 'We build things.';
        $hash = $this->hasher->descriptionHash($text);

        $this->assertSame($this->hashOf(['description' => $text]), $this->hashOf(['descriptionHash' => $hash]));
        $this->assertSame($this->hashOf(['description' => $text]), $this->hashOf(['description' => "We  build\u{00A0}things. "]));
        $this->assertNotSame($this->hashOf(), $this->hashOf(['description' => $text]));
        $this->assertNotSame($this->hashOf(['description' => $text]), $this->hashOf(['description' => 'We build other things.']));
    }

    public function test_a_description_that_is_blank_counts_as_no_description(): void
    {
        $this->assertSame($this->hashOf(), $this->hashOf(['description' => " \u{00A0} "]));
    }

    public function test_each_business_field_changes_the_hash(): void
    {
        $base = $this->hashOf();

        $changes = [
            'title' => ['title' => 'Senior PHP Engineer'],
            'employer' => ['employerName' => 'Other'],
            'role' => ['roleCode' => 'fullstack'],
            'seniority' => ['seniorityCode' => 'mid'],
            'work mode' => ['workMode' => ListingWorkMode::Remote],
            'office days' => ['officeDaysPerWeek' => 2],
            'locations' => ['locations' => [new ObservedLocation('city', 'Krakow', 'krakow', 'PL', false)]],
            'contracts' => ['contractCodes' => ['employment']],
            'salary amount' => ['salaries' => [new ObservedSalary(2_000_000, 2_900_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B')]],
            'salary currency' => ['salaries' => [new ObservedSalary(2_000_000, 2_800_000, 'EUR', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B')]],
            'salary tax basis' => ['salaries' => [new ObservedSalary(2_000_000, 2_800_000, 'PLN', SalaryPeriod::Month, TaxBasis::Gross, true, 'b2b', 'B2B')]],
            'technologies' => ['technologies' => [new ObservedTechnology('php', 'PHP')]],
            'technology requirement' => ['technologies' => [new ObservedTechnology('php', 'PHP', requirement: TermRequirement::Required), new ObservedTechnology('laravel', 'Laravel')]],
            'languages' => ['languageCodes' => ['en']],
            'published at' => ['publishedAt' => new DateTimeImmutable('2026-12-11 08:00:00+00:00')],
            'expires at' => ['expiresAt' => new DateTimeImmutable('2027-01-10 00:00:00+00:00')],
        ];

        foreach ($changes as $field => $override) {
            $this->assertNotSame($base, $this->hashOf($override), "Changing {$field} must change the hash.");
        }
    }

    public function test_timestamps_are_compared_as_utc_instants_at_second_precision(): void
    {
        $this->assertSame(
            $this->hashOf(['publishedAt' => new DateTimeImmutable('2026-12-10 08:00:00+00:00')]),
            $this->hashOf(['publishedAt' => new DateTimeImmutable('2026-12-10 09:00:00.750+01:00')]),
        );
    }

    public function test_an_unknown_location_hashes_its_raw_text_but_a_known_one_does_not(): void
    {
        $unknown = fn (string $raw): array => ['locations' => [new ObservedLocation('unknown', $raw, null, null, false)]];
        $known = fn (string $raw): array => ['locations' => [new ObservedLocation('city', $raw, 'warszawa', 'PL', false)]];

        $this->assertNotSame($this->hashOf($unknown('Springfield')), $this->hashOf($unknown('Shelbyville')));
        $this->assertSame($this->hashOf($known('Warszawa')), $this->hashOf($known('Warsaw')));
    }

    public function test_the_payload_holds_no_floats_and_only_integer_money(): void
    {
        $payload = $this->hasher->fingerprint(ListingFixtures::observed('source-1'))->payload;

        $this->assertNoFloats($payload);
        $this->assertSame(2_000_000, $payload['salaries'][0]['min']);
        $this->assertSame(2_800_000, $payload['salaries'][0]['max']);
    }

    private function assertNoFloats(mixed $value): void
    {
        $this->assertFalse(is_float($value), 'The canonical payload must not contain a float.');

        if (is_array($value)) {
            foreach ($value as $item) {
                $this->assertNoFloats($item);
            }
        }
    }

    public function test_money_in_the_application_code_is_never_a_float(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Listings';
        $offenders = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            if (preg_match('/\bfloat\b|\bdouble\b|\(float\)|floatval|\bround\(/', $contents) === 1) {
                $offenders[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        $this->assertSame([], $offenders, 'The Listings module must not use floating point numbers.');
    }
}
