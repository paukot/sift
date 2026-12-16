<?php

namespace App\Modules\Notifications\Presentation\Console;

use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Shared\Clock\Clock;
use Illuminate\Console\Command;

/**
 * Dispatches delivery jobs for due pending, deferred-quiet-hours, and retryable outbox entries.
 */
final class DispatchDueNotificationsCommand extends Command
{
    protected $signature = 'notifications:dispatch {--limit=200 : Maximum outbox rows to dispatch in one pass}';

    protected $description = 'Dispatch notification delivery jobs for due outbox items.';

    public function handle(
        NotificationOutboxRepository $outbox,
        NotificationJobDispatcher $dispatcher,
        Clock $clock,
    ): int {
        $limit = max(1, (int) $this->option('limit'));
        $ids = $outbox->dueIds($clock->now()->toDateTimeImmutable(), $limit);

        foreach ($ids as $outboxId) {
            $dispatcher->dispatch($outboxId);
        }

        $this->info(sprintf('Dispatched %d due notification outbox item(s).', count($ids)));

        return self::SUCCESS;
    }
}
