<?php

namespace App\Shared\Presentation;

/**
 * CSV for downloads. Titles, employer names and reasons come from job boards
 * and free text, and a spreadsheet runs a cell that starts like a formula, so
 * such a cell is prefixed with an apostrophe (OWASP, CSV injection). Numbers
 * stay numbers.
 */
final class Csv
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  list<array{key: string, label: string}>  $columns
     * @param  iterable<array<string, int|float|string|null>>  $rows
     */
    public static function encode(array $columns, iterable $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        assert($stream !== false);

        fputcsv($stream, array_map(self::cell(...), array_column($columns, 'label')), escape: '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map(static fn (array $column): string => self::cell($row[$column['key']] ?? null), $columns), escape: '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return (string) $csv;
    }

    private static function cell(int|float|string|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value) || is_numeric($value) || $value === '') {
            return (string) $value;
        }

        return in_array($value[0], self::FORMULA_STARTS, true) ? "'".$value : $value;
    }
}
