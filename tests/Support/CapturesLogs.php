<?php

namespace Tests\Support;

use App\Shared\Observability\AddLogContext;
use App\Shared\Observability\RedactSensitiveData;
use Illuminate\Log\Logger as LaravelLogger;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;

/**
 * Routes the default log channel to an in-memory Monolog handler that runs
 * the same context and redaction processors as the real channels.
 */
trait CapturesLogs
{
    private TestHandler $capturedLogs;

    protected function captureLogs(): void
    {
        config([
            'logging.channels.captured' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'processors' => [AddLogContext::class, RedactSensitiveData::class],
            ],
            'logging.default' => 'captured',
        ]);

        $channel = Log::channel('captured');
        $this->assertInstanceOf(LaravelLogger::class, $channel);

        $monolog = $channel->getLogger();
        $this->assertInstanceOf(MonologLogger::class, $monolog);

        $handler = $monolog->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        $this->capturedLogs = $handler;
    }

    /**
     * @return list<LogRecord>
     */
    protected function capturedRecords(string $message): array
    {
        return array_values(array_filter(
            $this->capturedLogs->getRecords(),
            static fn (LogRecord $record): bool => $record->message === $message,
        ));
    }
}
