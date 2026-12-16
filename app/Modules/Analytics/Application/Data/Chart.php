<?php

namespace App\Modules\Analytics\Application\Data;

/**
 * One measured table and, optionally, how to draw it. The table is the
 * authoritative form: it is what the page lists, what is exported, and what a
 * screen reader gets. `series` names the columns to draw against `category`.
 */
final readonly class Chart
{
    public const TABLE = 'table';

    public const LINE = 'line';

    public const BAR = 'bar';

    /**
     * @param  list<array{key: string, label: string}>  $columns
     * @param  list<array<string, int|float|string|null>>  $rows
     * @param  int  $sample  how many counted things the chart rests on
     * @param  list<string>  $series
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $columns,
        public array $rows,
        public int $sample,
        public string $sampleOf,
        public string $kind = self::TABLE,
        public ?string $category = null,
        public array $series = [],
        public array $notes = [],
    ) {}
}
