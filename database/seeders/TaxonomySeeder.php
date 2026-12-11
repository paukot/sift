<?php

namespace Database\Seeders;

use App\Modules\Taxonomy\Application\SyncTaxonomyDictionary;
use Illuminate\Database\Seeder;

/**
 * Materialises the in-code taxonomy dictionary so local and testing databases
 * have terms. Safe to run repeatedly: an unchanged dictionary adds no version.
 */
class TaxonomySeeder extends Seeder
{
    public function run(SyncTaxonomyDictionary $sync): void
    {
        $sync();
    }
}
