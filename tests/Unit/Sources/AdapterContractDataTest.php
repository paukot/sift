<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\AcquisitionMethod;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AdapterContractDataTest extends TestCase
{
    public function test_a_reference_defaults_to_in_scope_without_hints(): void
    {
        $reference = new ListingReference('fake_source', 'a-1', 'https://fake-source.test/jobs/a-1');

        $this->assertTrue($reference->inScope);
        $this->assertSame([], $reference->hints);
    }

    public function test_a_reference_keeps_json_safe_hints_and_the_scope_flag(): void
    {
        $hints = ['lastmod' => '2026-12-08', 'category' => 'php', 'count' => 3, 'flag' => true, 'none' => null, 'nested' => ['a' => [1, 2.5]]];

        $reference = new ListingReference('fake_source', 'a-1', 'https://fake-source.test/jobs/a-1', $hints, inScope: false);

        $this->assertSame($hints, $reference->hints);
        $this->assertFalse($reference->inScope);
    }

    public function test_a_reference_rejects_hints_that_are_not_json_safe(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ListingReference('fake_source', 'a-1', 'https://fake-source.test/jobs/a-1', ['body' => new DateTimeImmutable]);
    }

    public function test_a_reference_rejects_non_finite_numbers_in_hints(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ListingReference('fake_source', 'a-1', 'https://fake-source.test/jobs/a-1', ['score' => NAN]);
    }

    public function test_a_page_with_no_next_cursor_is_the_last_and_counts_skipped_references(): void
    {
        $page = new DiscoveryPage([], null, skippedOutOfScope: 4);

        $this->assertTrue($page->isLast());
        $this->assertSame(4, $page->skippedOutOfScope);
        $this->assertSame(0, (new DiscoveryPage([], null))->skippedOutOfScope);
    }

    public function test_an_inline_acquired_listing_has_no_status_and_no_body(): void
    {
        $acquired = new AcquiredListing(
            new ListingReference('fake_source', 'a-1', 'https://fake-source.test/jobs/a-1'),
            new AcquisitionProvenance('fake_source', 'https://fake-source.test/jobs/a-1', new DateTimeImmutable, 1, 'fake-1', 'hash'),
            ['title' => 'x'],
        );

        $this->assertNull($acquired->rawBody);
        $this->assertNull($acquired->httpStatus);
    }

    public function test_capabilities_default_to_no_detail_budget_and_a_weekly_recheck(): void
    {
        $capabilities = $this->capabilities();

        $this->assertSame(0, $capabilities->maxFetchesPerRun);
        $this->assertSame(7, $capabilities->recheckAfterDays);
    }

    public function test_capabilities_reject_a_negative_fetch_budget_and_a_zero_recheck_interval(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->capabilities(maxFetchesPerRun: -1);
    }

    public function test_a_zero_recheck_interval_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->capabilities(recheckAfterDays: 0);
    }

    private function capabilities(int $maxFetchesPerRun = 0, int $recheckAfterDays = 7): SourceCapabilities
    {
        return new SourceCapabilities(
            adapterVersion: 'x-1',
            acquisitionMethods: [AcquisitionMethod::Manual],
            supportsIncrementalCursor: false,
            requiresDetailFetch: true,
            providesPublicationDate: false,
            providesExpiration: false,
            supportsRawRetention: false,
            supportsDescriptionRetention: false,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 1,
            safeConcurrency: 1,
            maxFetchesPerRun: $maxFetchesPerRun,
            recheckAfterDays: $recheckAfterDays,
        );
    }
}
