<?php

namespace App\Modules\Operations\Presentation\Console;

use App\Modules\Operations\Application\RevokeSource;
use DomainException;
use Illuminate\Console\Command;

/**
 * Withdraws a source and deletes what its policy no longer permits keeping.
 * Destructive and not undoable, so it asks first; `--force` is for scripts.
 */
final class RevokeSourceCommand extends Command
{
    protected $signature = 'sources:revoke
        {source : The source code, for example just_join_it}
        {--reason= : Why access is withdrawn; kept on the policy and the audit trail}
        {--force : Do not ask for confirmation}';

    protected $description = 'Revoke a source: stop it, delete its stored text and retire its listings';

    public function handle(RevokeSource $revoke): int
    {
        $code = (string) $this->argument('source');
        $reason = trim((string) $this->option('reason'));

        if ($reason === '') {
            $this->components->error('Give the reason with --reason="...".');

            return self::INVALID;
        }

        $question = "Revoke {$code}? Its stored descriptions, raw files and quarantine records are deleted and cannot be restored.";

        if (! $this->option('force') && ! $this->confirm($question)) {
            $this->components->info('Nothing changed.');

            return self::SUCCESS;
        }

        try {
            $counts = $revoke($code, $reason);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($counts as $what => $count) {
            $this->components->twoColumnDetail(str_replace('_', ' ', $what), (string) $count);
        }

        $this->components->info("{$code} is revoked. Run `php artisan analytics:build` to refresh today's figures.");

        return self::SUCCESS;
    }
}
