<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Infrastructure\ScopeConfig;
use Illuminate\Config\Repository;
use PHPUnit\Framework\TestCase;

class ScopeConfigTest extends TestCase
{
    public function test_a_configured_list_is_trimmed_lowercased_and_stripped_of_blanks(): void
    {
        $config = new Repository(['scope' => [' PHP ', '', 7, 'Laravel']]);

        $this->assertSame(['php', 'laravel'], ScopeConfig::terms($config, 'scope', ['default']));
        $this->assertSame(['PHP', 'Laravel'], ScopeConfig::terms($config, 'scope', ['default'], lowercase: false));
    }

    public function test_only_a_missing_or_non_list_value_falls_back_to_the_defaults(): void
    {
        $config = new Repository(['empty' => [], 'scalar' => 'php']);

        $this->assertSame([], ScopeConfig::terms($config, 'empty', ['default']));
        $this->assertSame(['default'], ScopeConfig::terms($config, 'scalar', ['default']));
        $this->assertSame(['default'], ScopeConfig::terms($config, 'missing', ['default']));
    }
}
