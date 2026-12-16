<?php

namespace App\Modules\Operations\Presentation\Console;

use App\Modules\Operations\Application\CheckReleaseReadiness;
use Illuminate\Console\Command;

/**
 * Refuses a release whose configuration is not safe to reach over a network.
 */
final class PreflightCommand extends Command
{
    protected $signature = 'ops:preflight';

    protected $description = 'Check that the configuration is safe for a deployment';

    public function handle(CheckReleaseReadiness $readiness): int
    {
        $failed = 0;

        foreach ($readiness() as $result) {
            $this->components->twoColumnDetail($result['check'], $result['passed'] ? '<fg=green>ok</>' : '<fg=red>set '.$result['fix'].'</>');
            $failed += $result['passed'] ? 0 : 1;
        }

        if ($failed > 0) {
            $this->components->error("{$failed} check(s) failed.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
