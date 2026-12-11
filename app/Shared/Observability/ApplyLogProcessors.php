<?php

namespace App\Shared\Observability;

use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;

/**
 * Channel tap for Laravel's file drivers, which ignore a `processors` option:
 * adds the log context first and redaction last, so nothing added earlier can
 * reach a handler unredacted. Monolog runs the most recently pushed processor
 * first, hence the push order.
 */
final readonly class ApplyLogProcessors
{
    public function __construct(
        private AddLogContext $addLogContext,
        private RedactSensitiveData $redactSensitiveData,
    ) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            return;
        }

        $monolog->pushProcessor($this->redactSensitiveData);
        $monolog->pushProcessor($this->addLogContext);
    }
}
