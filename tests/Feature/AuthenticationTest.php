<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_EMAIL = 'owner@example.test';

    private const OWNER_PASSWORD = 'correct-horse-battery';

    private function createOwner(): User
    {
        config(['sift.owner.email' => self::OWNER_EMAIL]);

        return User::factory()->owner()->create([
            'email' => self::OWNER_EMAIL,
            'password' => self::OWNER_PASSWORD,
        ]);
    }

    /**
     * @return array{email: string, password: string}
     */
    private function ownerCredentials(): array
    {
        return ['email' => self::OWNER_EMAIL, 'password' => self::OWNER_PASSWORD];
    }

    public function test_guest_is_redirected_from_the_dashboard_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_guest_cannot_log_out(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_only_login_and_health_routes_are_reachable_without_authentication(): void
    {
        $publicRouteNames = ['login', 'login.store'];
        $publicUris = ['up'];
        $frameworkGuardedUriPrefixes = [
            // Horizon authorizes its own routes with the viewHorizon gate.
            'horizon',
            // The local disk route only serves signed URLs.
            'storage/',
        ];

        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->reject(fn (LaravelRoute $route): bool => in_array($route->getName(), $publicRouteNames, true)
                || in_array($route->uri(), $publicUris, true)
                || Str::startsWith($route->uri(), $frameworkGuardedUriPrefixes))
            ->reject(fn (LaravelRoute $route): bool => in_array('auth', $route->gatherMiddleware(), true))
            ->map(fn (LaravelRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'These routes are reachable without authentication.');
    }

    public function test_login_page_renders_the_login_component_for_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null)
            );
    }

    public function test_authenticated_user_is_redirected_away_from_the_login_page(): void
    {
        $this->actingAs($this->createOwner())
            ->get(route('login'))
            ->assertRedirect();
    }

    public function test_owner_logs_in_and_session_id_is_regenerated(): void
    {
        $this->createOwner();

        $this->get(route('login'));
        $sessionIdBeforeLogin = session()->getId();

        $this->post(route('login.store'), $this->ownerCredentials())
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertNotSame($sessionIdBeforeLogin, session()->getId());
    }

    public function test_login_accepts_the_email_in_any_letter_case(): void
    {
        $this->createOwner();

        $this->post(route('login.store'), [
            'email' => '  Owner@Example.TEST ',
            'password' => self::OWNER_PASSWORD,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_dashboard_renders_through_inertia_with_only_safe_user_fields(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('appName', config('app.name'))
                ->where('auth.user', [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'email' => self::OWNER_EMAIL,
                    'timezone' => $owner->timezone,
                    'isOwner' => true,
                ])
                ->where('flash.success', null)
                ->where('flash.error', null)
            );
    }

    public function test_wrong_password_shows_an_error_and_does_not_authenticate(): void
    {
        $this->createOwner();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => self::OWNER_EMAIL,
                'password' => 'not-the-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_unknown_email_gets_the_same_error_as_a_wrong_password(): void
    {
        $this->post(route('login.store'), [
            'email' => 'nobody@example.test',
            'password' => 'whatever-it-is',
        ])->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_soft_deleted_owner_cannot_log_in(): void
    {
        $this->createOwner()->delete();

        $this->post(route('login.store'), $this->ownerCredentials())
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_login_requires_an_email_and_a_password(): void
    {
        $this->post(route('login.store'), [])
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_the_configured_number_of_attempts(): void
    {
        config()->set('sift.login.max_attempts', 3);
        $this->createOwner();

        foreach (range(1, 3) as $attempt) {
            $this->post(route('login.store'), [
                'email' => self::OWNER_EMAIL,
                'password' => 'wrong-password-'.$attempt,
            ])->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }

        $this->post(route('login.store'), $this->ownerCredentials())
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->first('email'),
        );
        $this->assertGuest();
    }

    public function test_throttling_one_email_does_not_block_another_email(): void
    {
        config()->set('sift.login.max_attempts', 1);
        $this->createOwner();

        $this->post(route('login.store'), ['email' => 'other@example.test', 'password' => 'first-attempt']);
        $this->post(route('login.store'), ['email' => 'other@example.test', 'password' => 'second-attempt']);

        $this->post(route('login.store'), $this->ownerCredentials())
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_logout_invalidates_the_session_and_rotates_the_csrf_token(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->get(route('dashboard'));
        $sessionIdBeforeLogout = session()->getId();
        $tokenBeforeLogout = csrf_token();

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotSame($sessionIdBeforeLogout, session()->getId());
        $this->assertNotSame($tokenBeforeLogout, csrf_token());
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
