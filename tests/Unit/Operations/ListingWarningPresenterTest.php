<?php

namespace Tests\Unit\Operations;

use App\Modules\Operations\Presentation\Http\ListingWarningPresenter;
use App\Modules\Taxonomy\Application\Data\NormalizationWarning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class ListingWarningPresenterTest extends TestCase
{
    private const FALLBACK = 'Sift has no explanation for this warning yet.';

    /**
     * @return array<string, array{string}>
     */
    public static function emittedCodes(): array
    {
        $codes = [
            ...array_values((new ReflectionClass(NormalizationWarning::class))->getConstants()),
            // Raised by the board adapters.
            'seniority_missing',
            'seniority_not_in_title',
            'salary_missing',
            'salary_unparseable',
            'work_mode_unspecified',
            'work_mode_from_remote_possible',
            'list_page_truncated',
            'next_data_missing',
            'published_at_invalid',
            'expires_at_invalid',
            'expires_at_before_published_at',
            // Raised by ingestion.
            'description_missing',
        ];

        return array_combine($codes, array_map(static fn (string $code): array => [$code], $codes));
    }

    #[DataProvider('emittedCodes')]
    public function test_every_emitted_code_has_its_own_explanation(string $code): void
    {
        [$warning] = (new ListingWarningPresenter)->present([$code]);

        $this->assertSame($code, $warning['code']);
        $this->assertNotSame(self::FALLBACK, $warning['meaning']);
    }

    public function test_the_failed_labels_are_listed_once_per_code_and_field(): void
    {
        $warnings = (new ListingWarningPresenter)->present([
            ['code' => 'unmapped_label', 'field' => 'seniority', 'detail' => 'medium'],
            ['code' => 'unmapped_label', 'field' => 'seniority', 'detail' => 'medium'],
            ['code' => 'unmapped_label', 'field' => 'contract', 'detail' => 'Any'],
            ['code' => 'unknown_city', 'field' => 'location', 'detail' => 'Wola'],
            ['code' => 'unknown_city', 'field' => 'location', 'detail' => 'Oliwa'],
            ['code' => 'salary_missing', 'field' => null, 'detail' => null],
        ]);

        $this->assertSame(['unmapped_label', 'unmapped_label', 'unknown_city', 'salary_missing'], array_column($warnings, 'code'));
        $this->assertSame('A seniority label from the board was not recognised', $warnings[0]['title']);
        $this->assertSame(['medium'], $warnings[0]['details']);
        $this->assertSame('A contract label from the board was not recognised', $warnings[1]['title']);
        $this->assertSame(['Wola', 'Oliwa'], $warnings[2]['details']);
        $this->assertSame([], $warnings[3]['details']);
    }

    public function test_a_title_used_as_detail_is_not_repeated_as_a_found_label(): void
    {
        [$warning] = (new ListingWarningPresenter)->present([['code' => 'seniority_not_found', 'field' => 'seniority', 'detail' => 'PHP Developer']]);

        $this->assertSame([], $warning['details']);
    }

    public function test_unknown_places_of_a_bare_code_are_read_from_the_locations(): void
    {
        [$warning] = (new ListingWarningPresenter)->present(['unknown_city'], [
            ['kind' => 'city', 'raw' => 'Warszawa'],
            ['kind' => 'unknown', 'raw' => 'Piaseczno'],
            ['kind' => 'unknown', 'raw' => 'Wołomin'],
        ]);

        $this->assertSame(['Piaseczno', 'Wołomin'], $warning['details']);
    }

    public function test_an_unmapped_term_is_named_with_its_type(): void
    {
        [$warning] = (new ListingWarningPresenter)->present([['code' => 'unmapped_term', 'field' => 'technology', 'detail' => 'htmx']]);
        [$legacy] = (new ListingWarningPresenter)->present(['unmapped_term:technology:htmx']);

        $this->assertSame('The technology “htmx” was not linked', $warning['title']);
        $this->assertSame($warning, $legacy);
        $this->assertStringContainsString('taxonomy:sync', $warning['meaning']);
    }

    public function test_an_unknown_code_is_shown_readably(): void
    {
        [$warning] = (new ListingWarningPresenter)->present(['brand_new_code']);

        $this->assertSame(
            ['code' => 'brand_new_code', 'title' => 'Brand new code', 'meaning' => self::FALLBACK, 'details' => []],
            $warning,
        );
    }
}
