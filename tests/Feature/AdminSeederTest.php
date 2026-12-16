<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantMode;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_default_tenant_and_admin_with_the_development_password(): void
    {
        config()->set('sift.admin.password', null);
        config()->set('sift.admin.email', 'Admin@Example.test');

        $this->seed(AdminSeeder::class);

        $admin = User::query()->sole();

        $tenant = Tenant::query()->sole();

        $this->assertSame('admin@example.test', $admin->email);
        $this->assertTrue(Str::isUuid($admin->id));
        $this->assertTrue(Hash::check(AdminSeeder::DEVELOPMENT_PASSWORD, $admin->password));
        $this->assertSame(TenantMode::SingleAdmin, $tenant->mode);
        $this->assertSame($tenant->id, $admin->tenant_id);
        $this->assertTrue(Str::isUuid($tenant->id));
    }

    public function test_it_is_idempotent(): void
    {
        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_it_applies_the_configured_password_when_run_again(): void
    {
        config()->set('sift.admin.password', 'first-secret-value');
        $this->seed(AdminSeeder::class);

        config()->set('sift.admin.password', 'second-secret-value');
        $this->seed(AdminSeeder::class);

        $admin = User::query()->sole();

        $this->assertTrue(Hash::check('second-secret-value', $admin->password));
    }

    public function test_it_restores_a_soft_deleted_admin(): void
    {
        $this->seed(AdminSeeder::class);
        User::query()->sole()->delete();

        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, User::withTrashed()->count());
    }

    public function test_it_refuses_to_seed_without_a_password_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config()->set('sift.admin.password', '');

        try {
            (new AdminSeeder)->run();
            $this->fail('The seeder should have thrown.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ADMIN_PASSWORD', $exception->getMessage());
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_it_seeds_outside_local_and_testing_when_a_password_is_configured(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config()->set('sift.admin.password', 'a-long-production-secret');

        (new AdminSeeder)->run();

        $this->assertTrue(Hash::check('a-long-production-secret', User::query()->sole()->password));
    }
}
