<?php

namespace Database\Seeders;

use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Database\Seeder;

/**
 * Seeds every source of the policy catalog: the five target boards, all
 * disabled with a version 1 policy in REVIEWING, plus the fake source in the
 * local and testing environments. The definitions live in the catalog
 * (App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog), which
 * mirrors documentation/source-policies/*.yaml.
 *
 * Safe to run repeatedly: an unchanged policy creates no new version, and the
 * enabled flag of an existing source is never touched. Outside local and
 * testing, an existing policy is never replaced, so a reviewed policy cannot be
 * reset to its draft by re-seeding. `php artisan sources:publish-policy`
 * applies an updated catalog to an existing database in any environment.
 */
class SourceSeeder extends Seeder
{
    public function run(SourcePolicyCatalog $catalog, GetEffectivePolicy $effectivePolicy, PublishSourcePolicyVersion $publish): void
    {
        $mayReplaceExistingPolicies = app()->environment(['local', 'testing']);

        foreach ($catalog->definitions() as $definition) {
            $source = Source::query()->firstOrCreate(
                ['code' => $definition->code],
                [
                    'name' => $definition->name,
                    'base_url' => $definition->baseUrl,
                    'enabled' => $definition->enabled,
                    'health_status' => 'unknown',
                    'policy_status' => SourcePolicyStatus::Unreviewed,
                ],
            );

            $source->fill(['name' => $definition->name, 'base_url' => $definition->baseUrl])->save();

            $current = $effectivePolicy($definition->code);

            if ($current === null) {
                $publish($definition->code, $definition->terms, $definition->initialEffectiveFrom);
            } elseif ($mayReplaceExistingPolicies && $current->terms->status !== SourcePolicyStatus::Revoked) {
                $publish($definition->code, $definition->terms);
            }
        }
    }
}
