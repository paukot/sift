<?php

namespace Tests\Unit\Sources\NoFluffJobs;

use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\PostingDetailParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PostingDetailParserOfficeDaysTest extends TestCase
{
    private const FIXTURE_LOCATION = '"remote": 5,
          "hybridDesc": "2 dni w biurze"';

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function remoteDays(): iterable
    {
        yield 'one remote day leaves four in the office' => ['"remote": 1', 4];
        yield 'four remote days leave one in the office' => ['"remote": 4', 1];
        yield 'five remote days and no hybrid note is fully remote' => ['"remote": 5', 0];
        yield 'five remote days next to a hybrid note contradict each other' => [self::FIXTURE_LOCATION, null];
        yield 'zero is what fully remote postings carry too' => ['"remote": 0', null];
        yield 'a value outside the week' => ['"remote": 7', null];
        yield 'a text value' => ['"remote": "3"', null];
        yield 'no value' => ['"hybridDesc": "2 dni w biurze"', null];
    }

    #[DataProvider('remoteDays')]
    public function test_office_days_come_only_from_a_trustworthy_remote_day_count(string $location, ?int $expected): void
    {
        $html = file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/no_fluff_jobs/offer-full.html');
        $this->assertIsString($html);
        $this->assertStringContainsString(self::FIXTURE_LOCATION, $html);

        $parsed = (new PostingDetailParser)->parse(str_replace(self::FIXTURE_LOCATION, $location, $html));

        $this->assertSame($expected, $parsed['office_days_per_week'] ?? null, 'An unknown value is left out of the parsed page.');
    }
}
