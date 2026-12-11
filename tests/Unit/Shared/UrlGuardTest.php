<?php

namespace Tests\Unit\Shared;

use App\Shared\Http\UnsafeUrlException;
use App\Shared\Http\UnsafeUrlReason;
use App\Shared\Http\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHostResolver;

class UrlGuardTest extends TestCase
{
    private FakeHostResolver $resolver;

    private UrlGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new FakeHostResolver;
        $this->guard = new UrlGuard($this->resolver);
    }

    public function test_it_accepts_a_public_https_url(): void
    {
        $safeUrl = $this->guard->inspect('https://Example.test/jobs?page=2');

        $this->assertSame('example.test', $safeUrl->host);
        $this->assertSame('/jobs', $safeUrl->path);
        $this->assertSame('page=2', $safeUrl->query);
        $this->assertSame([FakeHostResolver::PUBLIC_ADDRESS], $safeUrl->resolvedAddresses);
    }

    /**
     * @return array<string, array{string, UnsafeUrlReason}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'file scheme' => ['file:///etc/passwd', UnsafeUrlReason::NonHttpScheme],
            'ftp scheme' => ['ftp://example.test/file', UnsafeUrlReason::NonHttpScheme],
            'gopher scheme' => ['gopher://example.test/', UnsafeUrlReason::NonHttpScheme],
            'credentials' => ['https://user:secret@example.test/', UnsafeUrlReason::CredentialsInUrl],
            'username only' => ['https://user@example.test/', UnsafeUrlReason::CredentialsInUrl],
            'no scheme' => ['example.test/jobs', UnsafeUrlReason::Malformed],
            'whitespace' => ['https://example.test/a b', UnsafeUrlReason::Malformed],
            'odd port' => ['https://example.test:8080/', UnsafeUrlReason::PortNotAllowed],
            'loopback ipv4' => ['http://127.0.0.1/', UnsafeUrlReason::PrivateAddress],
            'loopback ipv6' => ['http://[::1]/', UnsafeUrlReason::PrivateAddress],
            'private 10/8' => ['http://10.0.0.5/', UnsafeUrlReason::PrivateAddress],
            'private 172.16/12' => ['http://172.16.4.4/', UnsafeUrlReason::PrivateAddress],
            'private 192.168/16' => ['http://192.168.1.1/', UnsafeUrlReason::PrivateAddress],
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data/', UnsafeUrlReason::PrivateAddress],
            'unspecified' => ['http://0.0.0.0/', UnsafeUrlReason::PrivateAddress],
            'carrier grade nat' => ['http://100.64.0.1/', UnsafeUrlReason::PrivateAddress],
            'ipv4 mapped ipv6' => ['http://[::ffff:127.0.0.1]/', UnsafeUrlReason::PrivateAddress],
            'unique local ipv6' => ['http://[fd00::1]/', UnsafeUrlReason::PrivateAddress],
            'link local ipv6' => ['http://[fe80::1]/', UnsafeUrlReason::PrivateAddress],
            'nat64 loopback' => ['http://[64:ff9b::7f00:1]/', UnsafeUrlReason::PrivateAddress],
            'nat64 metadata' => ['http://[64:ff9b::a9fe:a9fe]/', UnsafeUrlReason::PrivateAddress],
            'local use nat64' => ['http://[64:ff9b:1::808:808]/', UnsafeUrlReason::PrivateAddress],
            '6to4 loopback' => ['http://[2002:7f00:1::]/', UnsafeUrlReason::PrivateAddress],
            '6to4 private' => ['http://[2002:c0a8:101::1]/', UnsafeUrlReason::PrivateAddress],
            'ipv4 compatible loopback' => ['http://[::7f00:1]/', UnsafeUrlReason::PrivateAddress],
            'ipv4 mapped hex loopback' => ['http://[::ffff:7f00:1]/', UnsafeUrlReason::PrivateAddress],
            'teredo' => ['http://[2001:0:4136:e378:8000:63bf:3fff:fdd2]/', UnsafeUrlReason::PrivateAddress],
            'unspecified ipv6' => ['http://[::]/', UnsafeUrlReason::PrivateAddress],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicAddressUrls(): array
    {
        return [
            'public ipv4' => ['http://8.8.8.8/'],
            'public ipv6' => ['http://[2606:4700:4700::1111]/'],
            'nat64 with a public ipv4' => ['http://[64:ff9b::808:808]/'],
            '6to4 with a public ipv4' => ['http://[2002:808:808::1]/'],
        ];
    }

    #[DataProvider('publicAddressUrls')]
    public function test_it_accepts_public_address_literals(string $url): void
    {
        $this->assertSame($url, $this->guard->inspect($url)->url);
    }

    #[DataProvider('unsafeUrls')]
    public function test_it_rejects_unsafe_urls(string $url, UnsafeUrlReason $expected): void
    {
        try {
            $this->guard->inspect($url);
            $this->fail('The URL should have been rejected.');
        } catch (UnsafeUrlException $exception) {
            $this->assertSame($expected, $exception->reason);
        }
    }

    public function test_it_rejects_a_host_name_that_resolves_to_a_private_address(): void
    {
        $this->resolver->map('internal.example.test', ['10.1.2.3']);

        $this->expectException(UnsafeUrlException::class);

        $this->guard->inspect('https://internal.example.test/');
    }

    public function test_it_rejects_a_host_when_any_resolved_address_is_private(): void
    {
        $this->resolver->map('mixed.example.test', [FakeHostResolver::PUBLIC_ADDRESS, '127.0.0.1']);

        $this->expectException(UnsafeUrlException::class);

        $this->guard->inspect('https://mixed.example.test/');
    }

    public function test_it_fails_closed_when_the_host_does_not_resolve(): void
    {
        $this->resolver->map('missing.example.test', []);

        try {
            $this->guard->inspect('https://missing.example.test/');
            $this->fail('The URL should have been rejected.');
        } catch (UnsafeUrlException $exception) {
            $this->assertSame(UnsafeUrlReason::UnresolvableHost, $exception->reason);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function redirectLocations(): array
    {
        return [
            'absolute' => ['https://other.test/x', 'https://other.test/x'],
            'scheme relative' => ['//other.test/x', 'https://other.test/x'],
            'absolute path' => ['/login', 'https://example.test/login'],
            'relative path' => ['next', 'https://example.test/jobs/next'],
            'file scheme stays visible to the guard' => ['file:///etc/passwd', 'file:///etc/passwd'],
        ];
    }

    #[DataProvider('redirectLocations')]
    public function test_it_resolves_redirect_locations_against_the_current_url(string $location, string $expected): void
    {
        $safeUrl = $this->guard->inspect('https://example.test/jobs/list');

        $this->assertSame($expected, $safeUrl->resolveReference($location));
    }
}
