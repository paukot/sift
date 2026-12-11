<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantMode;
use App\Models\User;
use Database\Seeders\OwnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class OwnerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_default_tenant_and_owner_with_the_development_password(): void
    {
        config()->set('sift.owner.password', null);
        config()->set('sift.owner.email', 'Owner@Example.test');

        $this->seed(OwnerSeeder::class);

        $owner = User::query()->sole();

        $tenant = Tenant::query()->sole();

        $this->assertSame('owner@example.test', $owner->email);
        $this->assertTrue(Str::isUuid($owner->id));
        $this->assertTrue(Hash::check(OwnerSeeder::DEVELOPMENT_PASSWORD, $owner->password));
        $this->assertSame(TenantMode::SingleOwner, $tenant->mode);
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertTrue(Str::isUuid($tenant->id));
    }

    public function test_it_is_idempotent(): void
    {
        $this->seed(OwnerSeeder::class);
        $this->seed(OwnerSeeder::class);

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_it_applies_the_configured_password_when_run_again(): void
    {
        config()->set('sift.owner.password', 'first-secret-value');
        $this->seed(OwnerSeeder::class);

        config()->set('sift.owner.password', 'second-secret-value');
        $this->seed(OwnerSeeder::class);

        $owner = User::query()->sole();

        $this->assertTrue(Hash::check('second-secret-value', $owner->password));
    }

    public function test_it_restores_a_soft_deleted_owner(): void
    {
        $this->seed(OwnerSeeder::class);
        User::query()->sole()->delete();

        $this->seed(OwnerSeeder::class);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, User::withTrashed()->count());
    }

    public function test_it_refuses_to_seed_without_a_password_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config()->set('sift.owner.password', '');

        try {
            (new OwnerSeeder)->run();
            $this->fail('The seeder should have thrown.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('OWNER_PASSWORD', $exception->getMessage());
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_it_seeds_outside_local_and_testing_when_a_password_is_configured(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config()->set('sift.owner.password', 'a-long-production-secret');

        (new OwnerSeeder)->run();

        $this->assertTrue(Hash::check('a-long-production-secret', User::query()->sole()->password));
    }
}
