<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Guards the rule that outbound HTTP exists only inside the policy-enforcing
 * client (docs/04, section 3): adapters and the rest of the app must go through
 * the policy-bound SourceHttpClient.
 */
class HttpAccessTest extends TestCase
{
    private const ALLOWED_FILES = [
        'Modules/Sources/Infrastructure/Http/PolicyEnforcingHttpClient.php',
        'Modules/Sources/Infrastructure/Http/PolicyEnforcingHttpClientFactory.php',
        // Sole HTTPS + Discord-host-allowlisted client for outbound notifications.
        'Modules/Notifications/Infrastructure/Discord/DiscordHttpClient.php',
        // Sole HTTPS + Gemini-host-only client for opted-in, policy-permitted summaries.
        'Modules/Summaries/Infrastructure/Gemini/GeminiHttpClient.php',
    ];

    private const RAW_HTTP_PATTERN = '/Facades\\\\Http\b|Illuminate\\\\Http\\\\Client|GuzzleHttp\\\\(Client|Handler)|\bcurl_(init|exec)\b|\b(file_get_contents|fopen)\(\s*[\'"]https?:|\bHttp::/';

    /**
     * @return list<string> Paths relative to app/.
     */
    private function applicationFiles(): array
    {
        $root = dirname(__DIR__, 3).'/app';
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }

    private function contentsOf(string $relativePath): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/app/'.$relativePath);
    }

    public function test_only_the_policy_enforcing_client_reaches_the_raw_http_client(): void
    {
        $offenders = [];

        foreach ($this->applicationFiles() as $file) {
            if (in_array($file, self::ALLOWED_FILES, true)) {
                continue;
            }

            if (preg_match(self::RAW_HTTP_PATTERN, $this->contentsOf($file)) === 1) {
                $offenders[] = $file;
            }
        }

        $this->assertSame([], $offenders, 'These files use raw HTTP access outside the policy-enforcing client.');
    }

    public function test_the_guard_pattern_detects_each_kind_of_raw_http_access(): void
    {
        foreach ([
            'use Illuminate\Support\Facades\Http;',
            'use Illuminate\Http\Client\Factory;',
            'use GuzzleHttp\Client;',
            '$handle = curl_init($url);',
            "file_get_contents('https://example.test')",
            'Http::get($url);',
        ] as $snippet) {
            $this->assertSame(1, preg_match(self::RAW_HTTP_PATTERN, $snippet), $snippet);
        }

        $this->assertSame(0, preg_match(self::RAW_HTTP_PATTERN, 'use App\Modules\Sources\Application\Contracts\SourceHttpClient;'));
    }

    public function test_every_adapter_directory_file_is_free_of_raw_http_access(): void
    {
        $adapterFiles = array_filter(
            $this->applicationFiles(),
            fn (string $file): bool => str_contains($file, '/Adapters/'),
        );

        $this->assertNotEmpty($adapterFiles);

        foreach ($adapterFiles as $file) {
            $this->assertSame(0, preg_match(self::RAW_HTTP_PATTERN, $this->contentsOf($file)), $file);
        }
    }
}
