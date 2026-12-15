<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Matching\Application\InstallPresetTemplates;
use Illuminate\Database\Seeder;

/**
 * Installs the shipped matching presets for the owner. They are not activated.
 * Needs the owner (OwnerSeeder) and the taxonomy (TaxonomySeeder) first, and is
 * safe to run repeatedly.
 */
class PresetTemplateSeeder extends Seeder
{
    public function run(InstallPresetTemplates $install): void
    {
        $owner = User::query()->where('email', mb_strtolower(config()->string('sift.owner.email')))->firstOrFail();

        $install($owner->tenant_id, $owner->id);
    }
}
