<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\TenantMode;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminSeeder extends Seeder
{
    /**
     * Password used when ADMIN_PASSWORD is empty in the local and testing environments only.
     */
    public const DEVELOPMENT_PASSWORD = 'password';

    /**
     * Create the default tenant and its admin. Safe to run repeatedly.
     *
     * @throws RuntimeException When no admin password is configured outside local and testing.
     */
    public function run(): void
    {
        $password = $this->resolvePassword();

        DB::transaction(function () use ($password): void {
            $tenant = Tenant::query()->firstOrCreate(
                [
                    'name' => config()->string('sift.tenant.name'),
                    'mode' => TenantMode::SingleAdmin,
                ],
            );

            $admin = User::withTrashed()->updateOrCreate(
                ['email' => mb_strtolower(config()->string('sift.admin.email'))],
                [
                    'tenant_id' => $tenant->id,
                    'name' => config()->string('sift.admin.name'),
                    'password' => $password,
                    'locale' => config()->string('sift.admin.locale'),
                    'timezone' => config()->string('sift.admin.timezone'),
                ],
            );

            $admin->forceFill(['role' => UserRole::Admin])->save();

            if ($admin->trashed()) {
                $admin->restore();
            }
        });
    }

    private function resolvePassword(): string
    {
        $configured = config('sift.admin.password');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (app()->environment(['local', 'testing'])) {
            return self::DEVELOPMENT_PASSWORD;
        }

        throw new RuntimeException('ADMIN_PASSWORD must be set to seed the admin account outside the local and testing environments.');
    }
}
