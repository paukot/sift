<?php

namespace Tests\Unit\Shared;

use App\Shared\Presentation\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    private const COLUMNS = [['key' => 'title', 'label' => 'Title'], ['key' => 'change', 'label' => 'Change']];

    /**
     * @return array<string, array{string}>
     */
    public static function formulas(): array
    {
        return [
            'equals' => ['=HYPERLINK("https://evil.test")'],
            'plus' => ['+1+cmd'],
            'minus' => ['-2+3'],
            'at' => ['@SUM(A1)'],
            'tab' => ["\t=1"],
        ];
    }

    #[DataProvider('formulas')]
    public function test_a_cell_a_spreadsheet_would_run_is_made_inert(string $value): void
    {
        $csv = Csv::encode(self::COLUMNS, [['title' => $value, 'change' => 0]]);
        $cells = str_getcsv(explode("\n", $csv, 2)[1], escape: '');

        $this->assertSame("'".$value, $cells[0]);
    }

    public function test_numbers_stay_numbers_and_missing_values_are_empty(): void
    {
        $this->assertSame("Title,Change\n,-5\n", Csv::encode(self::COLUMNS, [['title' => null, 'change' => -5]]));
    }
}
