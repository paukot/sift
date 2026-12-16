<?php

namespace Tests\Unit\Listings;

use App\Modules\Listings\Application\LifecycleThresholdsResolver;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\LifecycleThresholds;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LifecycleThresholdsTest extends TestCase
{
    /**
     * @return array<string, array{LifecycleStatus, int, LifecycleStatus}>
     */
    public static function transitions(): array
    {
        return [
            'active, none missing' => [LifecycleStatus::Active, 0, LifecycleStatus::Active],
            'active, one missing' => [LifecycleStatus::Active, 1, LifecycleStatus::Active],
            'active, stale threshold' => [LifecycleStatus::Active, 2, LifecycleStatus::Stale],
            'stale, below removal' => [LifecycleStatus::Stale, 3, LifecycleStatus::Stale],
            'stale, removal threshold' => [LifecycleStatus::Stale, 4, LifecycleStatus::Removed],
            'active, jumped past removal' => [LifecycleStatus::Active, 9, LifecycleStatus::Removed],
            'removed stays removed' => [LifecycleStatus::Removed, 0, LifecycleStatus::Removed],
            'stale with a reset counter stays stale' => [LifecycleStatus::Stale, 0, LifecycleStatus::Stale],
        ];
    }

    #[DataProvider('transitions')]
    public function test_the_default_thresholds_decide_the_next_status(LifecycleStatus $current, int $missing, LifecycleStatus $expected): void
    {
        $this->assertSame($expected, (new LifecycleThresholds)->statusAfter($current, $missing));
    }

    public function test_the_defaults_are_two_and_four(): void
    {
        $thresholds = new LifecycleThresholds;

        $this->assertSame(2, $thresholds->staleAfter);
        $this->assertSame(4, $thresholds->removedAfter);
    }

    public function test_invalid_thresholds_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LifecycleThresholds(staleAfter: 3, removedAfter: 3);
    }

    public function test_a_stale_threshold_below_one_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LifecycleThresholds(staleAfter: 0, removedAfter: 3);
    }

    public function test_the_resolver_uses_the_defaults_and_per_source_overrides(): void
    {
        $resolver = new LifecycleThresholdsResolver(new Repository(['sift' => ['lifecycle' => [
            'stale_after' => 2,
            'removed_after' => 4,
            'sources' => [
                'slow_board' => ['stale_after' => 3, 'removed_after' => 9],
                'partial_override' => ['removed_after' => 6],
            ],
        ]]]));

        $this->assertEquals(new LifecycleThresholds(2, 4), $resolver->forSource('any_board'));
        $this->assertEquals(new LifecycleThresholds(3, 9), $resolver->forSource('slow_board'));
        $this->assertEquals(new LifecycleThresholds(2, 6), $resolver->forSource('partial_override'));
    }

    public function test_the_resolver_fails_loudly_for_an_inconsistent_override(): void
    {
        $resolver = new LifecycleThresholdsResolver(new Repository(['sift' => ['lifecycle' => [
            'stale_after' => 2,
            'removed_after' => 4,
            'sources' => ['broken' => ['stale_after' => 5]],
        ]]]));

        $this->expectException(InvalidArgumentException::class);

        $resolver->forSource('broken');
    }

    public function test_the_application_config_ships_the_documented_defaults(): void
    {
        $config = require dirname(__DIR__, 3).'/config/sift.php';

        $this->assertSame(2, $config['lifecycle']['stale_after']);
        $this->assertSame(4, $config['lifecycle']['removed_after']);
        $this->assertSame([
            'no_fluff_jobs' => [
                'stale_after' => 3,
                'removed_after' => 6,
            ],
            'bulldogjob' => [
                'stale_after' => 3,
                'removed_after' => 6,
            ],
            'pracuj_pl' => [
                'stale_after' => 3,
                'removed_after' => 6,
            ],
        ], $config['lifecycle']['sources']);
    }
}
