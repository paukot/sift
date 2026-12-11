<?php

namespace App\Shared\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Monolog processor that adds the LogContext fields to every record. Fields
 * given explicitly at the call site win over the shared ones.
 */
final readonly class AddLogContext implements ProcessorInterface
{
    public function __construct(private LogContext $context) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $fields = $this->context->all();

        if ($fields === []) {
            return $record;
        }

        return $record->with(context: array_merge($fields, $record->context));
    }
}
