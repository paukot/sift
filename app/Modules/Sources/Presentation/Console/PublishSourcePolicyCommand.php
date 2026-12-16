<?php

namespace App\Modules\Sources\Presentation\Console;

use App\Modules\Sources\Application\PublishCatalogPolicy;
use DomainException;
use Illuminate\Console\Command;

/**
 * Publishes the policy catalog as new immutable policy versions. It is how the
 * owner applies an updated catalog on a database that was seeded earlier: the
 * seeder keeps an existing policy outside the local and testing environments.
 * Only sources whose policy differs from the catalog get a new version, so
 * running it twice changes nothing the second time, and the kill switch is
 * never touched.
 */
final class PublishSourcePolicyCommand extends Command
{
    protected $signature = 'sources:publish-policy
        {source? : The source code, for example just_join_it}
        {--all : Publish the catalog policy of every source}';

    protected $description = 'Publish the catalog policy of one source, or of all sources, as a new policy version when it differs';

    public function handle(PublishCatalogPolicy $publishCatalogPolicy): int
    {
        $code = $this->argument('source');
        $all = (bool) $this->option('all');

        if (($code === null) === ! $all) {
            $this->components->error('Give a source code or use --all, not both and not neither.');

            return self::INVALID;
        }

        $codes = $all ? $publishCatalogPolicy->sourceCodes() : [(string) $code];
        $failed = false;
        $published = 0;

        foreach ($codes as $sourceCode) {
            try {
                $result = $publishCatalogPolicy->forSource($sourceCode);
            } catch (DomainException $exception) {
                $this->components->error($exception->getMessage());
                $failed = true;

                continue;
            }

            if (! $result->published) {
                $this->components->twoColumnDetail($sourceCode, ($result->revoked ? 'revoked, left alone' : 'unchanged').' (version '.$result->version.')');

                continue;
            }

            $published++;
            $this->components->twoColumnDetail($sourceCode, '<fg=green>published version '.$result->version.'</>');

            foreach ($result->changes as $change) {
                $this->line('    '.$change);
            }
        }

        if (! $failed) {
            $this->components->info($published === 0 ? 'Nothing to publish.' : 'Published '.$published.' policy '.($published === 1 ? 'version' : 'versions').'.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
