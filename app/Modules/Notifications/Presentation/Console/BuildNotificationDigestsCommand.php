<?php

namespace App\Modules\Notifications\Presentation\Console;

use App\Modules\Notifications\Application\BuildNotificationDigests;
use Illuminate\Console\Command;

/**
 * Evaluates hourly batch and daily digest rules and enqueues due digest outbox items.
 */
final class BuildNotificationDigestsCommand extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Build due hourly batch and daily digest notifications.';

    public function handle(BuildNotificationDigests $builder): int
    {
        $count = ($builder)();

        $this->info(sprintf('Enqueued %d notification digest(s).', $count));

        return self::SUCCESS;
    }
}
