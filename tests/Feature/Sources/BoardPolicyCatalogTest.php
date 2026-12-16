<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\RequestTarget;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog;
use Illuminate\Config\Repository;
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

    public function test_every_real_board_is_disabled_approved_and_limited_to_working_hours_by_default(): void
    {
        $catalog = new BoardPolicyCatalog(false);

        foreach (self::BOARDS as $code) {
            $board = $catalog->find($code);
            $this->assertNotNull($board, $code);
            $this->assertFalse($board->enabled, $code);
            $this->assertSame(SourcePolicyStatus::Approved, $board->terms->status, $code);
            $this->assertTrue($board->terms->permissions->automatedAccess, $code);
            $this->assertTrue($board->terms->permissions->storeDescription, $code);
            $this->assertTrue($board->terms->permissions->thirdPartyAi, $code);
            $this->assertTrue($board->terms->permissions->allowsMetadata('published_at'), $code);
            $this->assertSame(6, $board->terms->requestsPerMinute, $code);
            $this->assertSame(7, $board->terms->rawBodyRetentionDays, $code);
            $this->assertEquals(PollingWindow::workingHours(), $board->terms->pollingWindow, $code);
            $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $board->terms->pollingWindow?->describe(), $code);
        }
    }

    public function test_the_rate_window_and_retention_come_from_configuration_within_bounds(): void
    {
        $config = new Repository([
            'sift' => [
                'collection' => [
                    'window' => ['any_time' => false, 'days' => [6, 7], 'start' => '09:30', 'end' => '12:00', 'timezone' => 'America/New_York'],
                    'raw_body_retention_days' => 500,
                ],
                'sources' => [
                    'pracuj_pl' => [
                        'requests_per_minute' => 99,
                        'max_concurrency' => 0,
                        'window' => ['own' => true, 'any_time' => true, 'days' => [1], 'start' => '08:00', 'end' => '09:00', 'timezone' => 'UTC'],
                    ],
                    'bulldogjob' => [
                        'requests_per_minute' => 12,
                        'window' => ['own' => false, 'any_time' => true, 'days' => [1], 'start' => '08:00', 'end' => '09:00', 'timezone' => 'UTC'],
                    ],
                    'no_fluff_jobs' => [
                        'window' => ['own' => true, 'any_time' => false, 'days' => [1], 'start' => '18:00', 'end' => '08:00', 'timezone' => 'UTC'],
                    ],
                ],
            ],
        ]);
        $catalog = new BoardPolicyCatalog(false, $config);

        $pracuj = $catalog->find('pracuj_pl');
        $this->assertNotNull($pracuj);
        $this->assertSame(30, $pracuj->terms->requestsPerMinute, 'Capped at 30 rpm.');
        $this->assertSame(1, $pracuj->terms->maxConcurrency, 'At least one request at a time.');
        $this->assertSame(90, $pracuj->terms->rawBodyRetentionDays, 'Capped at 90 days.');
        $this->assertNull($pracuj->terms->pollingWindow, 'Its own window says any time.');

        $bulldog = $catalog->find('bulldogjob');
        $this->assertNotNull($bulldog);
        $this->assertSame(12, $bulldog->terms->requestsPerMinute);
        $this->assertSame('Sat,Sun 09:30-12:00 America/New_York', $bulldog->terms->pollingWindow?->describe(), 'An own window that is off is ignored.');

        $this->assertEquals(PollingWindow::workingHours(), $catalog->find('no_fluff_jobs')?->terms->pollingWindow, 'A window that cannot be built falls back to working hours.');
    }

    public function test_every_page_of_a_board_is_allowed_except_login_account_and_apply_pages(): void
    {
        $terms = (new BoardPolicyCatalog(false))->find('no_fluff_jobs')?->terms;
        $this->assertNotNull($terms);

        $allowed = fn (string $url): bool => ($target = RequestTarget::fromUrl($url)) !== null
            && $terms->allowsPath($target) && ! $terms->forbidsPath($target);

        $this->assertTrue($allowed('https://nofluffjobs.com/pl/php?page=2'));
        $this->assertTrue($allowed('https://nofluffjobs.com/pl/job/senior-php-developer'));
        $this->assertTrue($allowed('https://nofluffjobs.com/api/search'));
        $this->assertFalse($allowed('https://nofluffjobs.com/login'));
        $this->assertFalse($allowed('https://nofluffjobs.com/account/settings'));
        $this->assertFalse($allowed('https://nofluffjobs.com/pl/job/senior-php-developer/apply'));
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
