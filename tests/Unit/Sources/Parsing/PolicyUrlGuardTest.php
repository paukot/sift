<?php

namespace Tests\Unit\Sources\Parsing;

use App\Modules\Sources\Infrastructure\Parsing\PolicyUrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PolicyFixtures;

class PolicyUrlGuardTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function urls(): array
    {
        return [
            'allowed host and path' => ['https://fake-source.test/jobs/1', true],
            'other host' => ['https://evil.example/jobs/1', false],
            'path outside the allowlist' => ['https://fake-source.test/about', false],
            'forbidden path' => ['https://fake-source.test/api/jobs', false],
            'not an absolute URL' => ['/jobs/1', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_it_permits_only_urls_the_policy_allows(string $url, bool $expected): void
    {
        $this->assertSame($expected, PolicyUrlGuard::permits($url, PolicyFixtures::policy()));
    }
}
