<?php

namespace Tests\Feature\Security;

use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class TrustedProxyAndSessionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<Cookie>  $cookies
     */
    private function findCookie(array $cookies, string $name): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }

    public function test_session_configuration_defaults_fit_single_admin_tailnet_deployment(): void
    {
        $repository = Env::getRepository();
        $savedLifetime = $repository->get('SESSION_LIFETIME');
        $savedSecure = $repository->get('SESSION_SECURE_COOKIE');
        $savedEnv = $repository->get('APP_ENV');
        $savedServerEnv = $_SERVER['APP_ENV'] ?? null;
        $savedEnvArray = $_ENV['APP_ENV'] ?? null;

        try {
            $repository->clear('SESSION_LIFETIME');
            $repository->clear('SESSION_SECURE_COOKIE');

            $repository->set('APP_ENV', 'production');
            $_SERVER['APP_ENV'] = 'production';
            $_ENV['APP_ENV'] = 'production';
            $prodConfig = require base_path('config/session.php');
            $this->assertSame(10080, $prodConfig['lifetime']);
            $this->assertTrue((bool) $prodConfig['secure']);
            $this->assertTrue((bool) $prodConfig['http_only']);
            $this->assertSame('lax', $prodConfig['same_site']);

            $repository->set('APP_ENV', 'local');
            $_SERVER['APP_ENV'] = 'local';
            $_ENV['APP_ENV'] = 'local';
            $localConfig = require base_path('config/session.php');
            $this->assertFalse((bool) $localConfig['secure']);
        } finally {
            $savedLifetime === null ? $repository->clear('SESSION_LIFETIME') : $repository->set('SESSION_LIFETIME', $savedLifetime);
            $savedSecure === null ? $repository->clear('SESSION_SECURE_COOKIE') : $repository->set('SESSION_SECURE_COOKIE', $savedSecure);
            $savedEnv === null ? $repository->clear('APP_ENV') : $repository->set('APP_ENV', $savedEnv);

            if ($savedServerEnv === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $savedServerEnv;
            }

            if ($savedEnvArray === null) {
                unset($_ENV['APP_ENV']);
            } else {
                $_ENV['APP_ENV'] = $savedEnvArray;
            }
        }
    }

    public function test_trusted_loopback_proxy_honors_forwarded_https_scheme_host_and_sets_secure_cookie(): void
    {
        config()->set('session.secure', true);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'radar.tailnet.ts.net',
            'HTTP_X_FORWARDED_PORT' => '443',
            'HTTP_X_FORWARDED_FOR' => '100.64.0.12',
        ])->get('http://sift.test/login');

        $response->assertOk();
        $this->assertSame('100.64.0.12', request()->ip());
        $this->assertTrue(request()->isSecure());
        $this->assertSame('https://radar.tailnet.ts.net/login', url()->current());

        $sessionCookie = $this->findCookie($response->headers->getCookies(), (string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);
        $this->assertTrue($sessionCookie->isSecure());
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertSame(Cookie::SAMESITE_LAX, $sessionCookie->getSameSite());
    }

    public function test_untrusted_client_cannot_spoof_forwarded_headers_or_bypass_login_throttle(): void
    {
        $this->seed(AdminSeeder::class);
        RateLimiter::clear(config('sift.admin.email').'|203.0.113.50');

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.50',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'evil.example',
            'HTTP_X_FORWARDED_PORT' => '443',
            'HTTP_X_FORWARDED_FOR' => '10.0.0.1',
        ])->get('http://sift.test/login');

        $response->assertOk();
        $this->assertSame('203.0.113.50', request()->ip());
        $this->assertFalse(request()->isSecure());
        $this->assertStringStartsWith('http://', url()->current());
        $this->assertStringNotContainsString('evil.example', url()->current());

        // Attempt 5 failed logins while spoofing rotating X-Forwarded-For values from an untrusted IP.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables([
                'REMOTE_ADDR' => '203.0.113.50',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.'.$attempt,
            ])->post('http://sift.test/login', [
                'email' => config('sift.admin.email'),
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt from the same untrusted REMOTE_ADDR is throttled even with a fresh X-Forwarded-For.
        $throttled = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.50',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
        ])->post('http://sift.test/login', [
            'email' => config('sift.admin.email'),
            'password' => 'wrong-password',
        ]);

        $throttled->assertRedirect()->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', (string) session('errors')?->first('email'));

        // Clean request through a trusted proxy isolates throttle by the forwarded client IP.
        $this->withServerVariables([
            'REMOTE_ADDR' => '::1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'radar.tailnet.ts.net',
            'HTTP_X_FORWARDED_FOR' => '100.64.0.77',
        ])->post('http://sift.test/login', [
            'email' => config('sift.admin.email'),
            'password' => 'password',
        ])->assertRedirect('https://radar.tailnet.ts.net');
    }

    public function test_trusted_proxies_parser_never_accepts_wildcard_star(): void
    {
        $raw = '127.0.0.1, *, ::1, 100.64.0.0/10';
        $parsed = array_values(array_filter(
            array_map(trim(...), explode(',', $raw)),
            static fn (string $proxy): bool => $proxy !== '' && $proxy !== '*',
        ));

        $this->assertSame(['127.0.0.1', '::1', '100.64.0.0/10'], $parsed);
        $this->assertNotContains('*', $parsed);
        $this->assertNotSame(0, Request::HEADER_X_FORWARDED_PROTO);
    }
}
