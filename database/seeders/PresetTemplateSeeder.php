<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Matching\Application\InstallPresetTemplates;
use Illuminate\Database\Seeder;

/**
 * Installs the shipped matching presets for the admin. They are not activated.
 * Needs the admin (AdminSeeder) and the taxonomy (TaxonomySeeder) first, and is
 * safe to run repeatedly.
 */
class PresetTemplateSeeder extends Seeder
{
    public function run(InstallPresetTemplates $install): void
    {
        $admin = User::query()->where('email', mb_strtolower(config()->string('sift.admin.email')))->firstOrFail();

        $install($admin->tenant_id, $admin->id);
    }
}
