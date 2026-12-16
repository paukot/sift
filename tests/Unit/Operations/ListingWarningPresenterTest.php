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

    public function test_unknown_places_are_named(): void
    {
        [$warning] = (new ListingWarningPresenter)->present(['unknown_city'], [
            ['kind' => 'city', 'raw' => 'Warszawa'],
            ['kind' => 'unknown', 'raw' => 'Piaseczno'],
            ['kind' => 'unknown', 'raw' => 'Wołomin'],
        ]);

        $this->assertStringEndsWith('Not recognised: Piaseczno, Wołomin.', $warning['meaning']);
    }

    public function test_an_unmapped_term_is_named_with_its_type(): void
    {
        [$warning] = (new ListingWarningPresenter)->present(['unmapped_term:technology:htmx']);

        $this->assertSame('The technology “htmx” was not linked', $warning['title']);
        $this->assertStringContainsString('taxonomy:sync', $warning['meaning']);
    }

    public function test_an_unknown_code_is_shown_readably(): void
    {
        [$warning] = (new ListingWarningPresenter)->present(['brand_new_code']);

        $this->assertSame(
            ['code' => 'brand_new_code', 'title' => 'Brand new code', 'meaning' => self::FALLBACK],
            $warning,
        );
    }
}
