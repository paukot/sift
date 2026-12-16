<?php

namespace Tests\Unit\Summaries;

use App\Modules\Summaries\Domain\PersonalDataRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonalDataRedactorTest extends TestCase
{
    #[DataProvider('lines')]
    public function test_contact_details_are_removed_and_job_facts_are_kept(string $line, string $expected): void
    {
        $this->assertSame($expected, (new PersonalDataRedactor)->redact($line));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lines(): array
    {
        return [
            'email' => ['Send your CV to anna.nowak@firma.example.pl today', 'Send your CV to today'],
            'link' => ['Details at https://firma.test/jobs?ref=1 and www.firma.test', 'Details at and'],
            'profile path' => ['See linkedin.com/in/anna-nowak for the team', 'See for the team'],
            'handle' => ['Ping @anna_nowak', 'Ping'],
            'international number' => ['Call +48 600-700-800 now', 'Call now'],
            'local number' => ['Phone 600 700 800', 'Phone'],
            'unspaced number' => ['Phone 600700800', 'Phone'],
            'english contact line' => ['Contact person: Anna Nowak', ''],
            'polish contact line' => ['Osoba kontaktowa: Anna Nowak', ''],
            'only punctuation left' => ['anna@firma.test.', ''],
            'salary range' => ['Salary 20 000 - 28 000 PLN', 'Salary 20 000 - 28 000 PLN'],
            'large yearly salary' => ['Budget 120 000 150 000 per year', 'Budget 120 000 150 000 per year'],
            'versions and years' => ['PHP 8.5, Laravel 13, since 2024', 'PHP 8.5, Laravel 13, since 2024'],
        ];
    }
}
