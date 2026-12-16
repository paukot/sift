<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\TenantMode;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OwnerSeeder extends Seeder
{
    /**
     * Password used when OWNER_PASSWORD is empty in the local and testing environments only.
     */
    public const DEVELOPMENT_PASSWORD = 'password';

    /**
     * Create the default tenant and its owner. Safe to run repeatedly.
     *
     * @throws RuntimeException When no owner password is configured outside local and testing.
     */
    public function run(): void
    {
        $password = $this->resolvePassword();

        DB::transaction(function () use ($password): void {
            $tenant = Tenant::query()->firstOrCreate(
                [
                    'name' => config()->string('sift.tenant.name'),
                    'mode' => TenantMode::SingleOwner,
                ],
            );

            $owner = User::withTrashed()->updateOrCreate(
                ['email' => mb_strtolower(config()->string('sift.owner.email'))],
                [
                    'tenant_id' => $tenant->id,
                    'name' => config()->string('sift.owner.name'),
                    'password' => $password,
                    'locale' => config()->string('sift.owner.locale'),
                    'timezone' => config()->string('sift.owner.timezone'),
                ],
            );

            $owner->forceFill(['role' => UserRole::Owner])->save();

            if ($owner->trashed()) {
                $owner->restore();
            }
        });
    }

    private function resolvePassword(): string
    {
        $configured = config('sift.owner.password');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (app()->environment(['local', 'testing'])) {
            return self::DEVELOPMENT_PASSWORD;
        }

        throw new RuntimeException('OWNER_PASSWORD must be set to seed the owner account outside the local and testing environments.');
    }
}
