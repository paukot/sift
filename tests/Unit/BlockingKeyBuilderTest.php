<?php

namespace Tests\Unit;

use App\Modules\Deduplication\Domain\BlockingConfig;
use App\Modules\Deduplication\Domain\BlockingKey;
use App\Modules\Deduplication\Domain\BlockingKeyBuilder;
use App\Modules\Deduplication\Domain\BlockingKeyKind;
use App\Modules\Deduplication\Domain\BlockingListingInput;
use App\Modules\Deduplication\Domain\BlockingSalaryInput;
use PHPUnit\Framework\TestCase;

final class BlockingKeyBuilderTest extends TestCase
{
    public function test_keys_are_stable_across_order_whitespace_case_and_polish_diacritics(): void
    {
        $builder = new BlockingKeyBuilder;

        $first = new BlockingListingInput(
            employerName: '  Żółć   Software Sp. z o.o. ',
            employerDomain: 'WWW.ZOLC.PL',
            title: 'Senior PHP / Laravel Developer',
            roleTermId: 'role-backend',
            cities: ['Łódź', 'Wrocław'],
            isRemote: true,
            techTermIds: ['tech-redis', 'tech-php', 'tech-laravel'],
            descriptionHash: 'AABBCCDD',
            publishedTimestamp: 1797000000,
            salaries: [
                new BlockingSalaryInput('PLN', 'month', 'net_plus_vat', 2_000_000, 2_400_000),
            ],
        );

        $second = new BlockingListingInput(
            employerName: 'zolc software sp z o.o',
            employerDomain: 'zolc.pl',
            title: '  SENIOR   php   laravel  developer ',
            roleTermId: 'role-backend',
            cities: ['Wroclaw', 'Lodz'],
            isRemote: true,
            techTermIds: ['tech-laravel', 'tech-php', 'tech-redis'],
            descriptionHash: 'aabbccdd',
            publishedTimestamp: 1797000000,
            salaries: [
                new BlockingSalaryInput('pln', 'MONTH', 'NET_PLUS_VAT', 2_000_000, 2_400_000),
            ],
        );

        $keysA = $builder->build($first);
        $keysB = $builder->build($second);

        $this->assertEquals($keysA, $keysB);
        $this->assertNotEmpty($keysA);
    }

    public function test_missing_employer_yields_no_employer_based_keys(): void
    {
        $builder = new BlockingKeyBuilder;

        $keys = $builder->build(new BlockingListingInput(
            employerName: '   ',
            employerDomain: null,
            title: 'Senior PHP Developer',
            roleTermId: 'role-backend',
            cities: ['Warsaw'],
            isRemote: true,
            techTermIds: ['tech-php'],
            descriptionHash: 'fingerprint-1',
            publishedTimestamp: 1797000000,
            salaries: [],
        ));

        $kinds = array_map(static fn (BlockingKey $key): BlockingKeyKind => $key->kind, $keys);

        $this->assertSame([BlockingKeyKind::DescriptionFingerprint], $kinds);
    }

    public function test_overlapping_publication_windows_and_salary_bands_share_a_key(): void
    {
        $builder = new BlockingKeyBuilder;
        $config = new BlockingConfig(publicationWindowDays: 14, salaryBandWidthMinor: 200_000);

        $a = new BlockingListingInput(
            employerName: 'Acme Corp',
            employerDomain: 'acme.test',
            title: 'Backend Engineer',
            roleTermId: 'role-backend',
            cities: [],
            isRemote: false,
            techTermIds: ['tech-php'],
            descriptionHash: null,
            publishedTimestamp: 1797000000,
            salaries: [new BlockingSalaryInput('PLN', 'month', 'net_plus_vat', 2_000_000, 2_200_000)],
        );

        $b = new BlockingListingInput(
            employerName: 'Acme Corp',
            employerDomain: 'acme.test',
            title: 'PHP Backend Dev',
            roleTermId: 'role-backend',
            cities: [],
            isRemote: false,
            techTermIds: ['tech-php'],
            descriptionHash: null,
            publishedTimestamp: 1797000000 + (10 * 86400),
            salaries: [new BlockingSalaryInput('PLN', 'month', 'net_plus_vat', 2_100_000, 2_300_000)],
        );

        $hashesA = array_map(static fn (BlockingKey $k): string => $k->kind->value.':'.$k->hash, $builder->build($a, $config));
        $hashesB = array_map(static fn (BlockingKey $k): string => $k->kind->value.':'.$k->hash, $builder->build($b, $config));

        $shared = array_values(array_intersect($hashesA, $hashesB));

        $this->assertNotEmpty($shared);
        $this->assertTrue(
            count(array_filter($shared, static fn (string $key): bool => str_starts_with($key, 'emp_tech_win_'))) >= 1
        );
        $this->assertTrue(
            count(array_filter($shared, static fn (string $key): bool => str_starts_with($key, 'domain_sal_'))) >= 1
        );
    }
}
