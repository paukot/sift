<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog;
use Tests\TestCase;

class BoardPolicyCatalogTest extends TestCase
{
    private const BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    public function test_the_container_binds_the_catalog_with_the_fake_source_in_the_testing_environment(): void
    {
        $catalog = $this->app->make(SourcePolicyCatalog::class);

        $this->assertInstanceOf(BoardPolicyCatalog::class, $catalog);
        $this->assertSame([...self::BOARDS, 'fake_source'], array_map(fn ($definition): string => $definition->code, $catalog->definitions()));
    }

    public function test_the_fake_source_is_left_out_of_other_environments(): void
    {
        $this->app['env'] = 'production';

        $codes = array_map(fn ($definition): string => $definition->code, $this->app->make(SourcePolicyCatalog::class)->definitions());

        $this->assertSame(self::BOARDS, $codes);
        $this->assertNull($this->app->make(SourcePolicyCatalog::class)->find('fake_source'));
    }

    public function test_unapproved_boards_are_disabled_under_review_and_every_board_is_limited_to_working_hours(): void
    {
        $catalog = new BoardPolicyCatalog(false);

        foreach (['the_protocol', 'pracuj_pl'] as $code) {
            $definition = $catalog->find($code);

            $this->assertNotNull($definition, $code);
            $this->assertSame($code, $definition->code);
            $this->assertFalse($definition->enabled, $code);
            $this->assertSame(SourcePolicyStatus::Reviewing, $definition->terms->status, $code);
            $this->assertFalse($definition->terms->permissions->automatedAccess, $code);
            $this->assertEquals(PollingWindow::workingHours(), $definition->terms->pollingWindow, $code);
            $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $definition->terms->pollingWindow?->describe(), $code);
        }

        foreach (['just_join_it', 'no_fluff_jobs', 'bulldogjob'] as $restrictedCode) {
            $restricted = $catalog->find($restrictedCode);
            $this->assertNotNull($restricted, $restrictedCode);
            $this->assertFalse($restricted->enabled, $restrictedCode);
            $this->assertSame(SourcePolicyStatus::Restricted, $restricted->terms->status, $restrictedCode);
            $this->assertTrue($restricted->terms->permissions->automatedAccess, $restrictedCode);
            $this->assertFalse($restricted->terms->permissions->storeDescription, $restrictedCode);
            $this->assertFalse($restricted->terms->permissions->thirdPartyAi, $restrictedCode);
            $this->assertEquals(PollingWindow::workingHours(), $restricted->terms->pollingWindow, $restrictedCode);
        }
    }

    public function test_the_fake_source_is_enabled_approved_and_has_no_window(): void
    {
        $definition = (new BoardPolicyCatalog(true))->find('fake_source');

        $this->assertNotNull($definition);
        $this->assertTrue($definition->enabled);
        $this->assertSame(SourcePolicyStatus::Approved, $definition->terms->status);
        $this->assertNull($definition->terms->pollingWindow);
    }

    public function test_an_unknown_source_is_not_in_the_catalog(): void
    {
        $this->assertNull((new BoardPolicyCatalog(true))->find('no_such_board'));
    }
}
