<?php

namespace App\Shared\Observability;

use InvalidArgumentException;

/**
 * The structured-log context of the current request, command or job: the
 * correlation ID plus source, policy, adapter, run and job identifiers
 * (docs/09, section 4). The AddLogContext processor copies it onto every log
 * record, so call sites never repeat it.
 *
 * Only the keys listed in KEYS are accepted, and only scalar identifiers, so
 * bodies, descriptions and secrets cannot be attached by accident.
 */
final class LogContext
{
    public const CORRELATION_ID = 'correlation_id';

    public const SOURCE_CODE = 'source_code';

    public const SOURCE_POLICY_VERSION = 'source_policy_version';

    public const ADAPTER_VERSION = 'adapter_version';

    public const INGESTION_RUN_ID = 'ingestion_run_id';

    public const FETCH_TASK_ID = 'fetch_task_id';

    public const JOB_ID = 'job_id';

    public const QUEUE = 'queue';

    public const ATTEMPT = 'attempt';

    /** @var list<string> */
    public const KEYS = [
        self::CORRELATION_ID,
        self::SOURCE_CODE,
        self::SOURCE_POLICY_VERSION,
        self::ADAPTER_VERSION,
        self::INGESTION_RUN_ID,
        self::FETCH_TASK_ID,
        self::JOB_ID,
        self::QUEUE,
        self::ATTEMPT,
    ];

    /** @var array<string, scalar> */
    private array $fields = [];

    public function correlationId(): ?CorrelationId
    {
        $value = $this->fields[self::CORRELATION_ID] ?? null;

        return is_string($value) ? CorrelationId::tryFromString($value) : null;
    }

    public function useCorrelationId(CorrelationId $correlationId): void
    {
        $this->fields[self::CORRELATION_ID] = $correlationId->value;
    }

    /**
     * The current correlation ID, starting a new one when none is set.
     */
    public function ensureCorrelationId(): CorrelationId
    {
        $current = $this->correlationId();

        if ($current !== null) {
            return $current;
        }

        $generated = CorrelationId::generate();
        $this->useCorrelationId($generated);

        return $generated;
    }

    /**
     * Add or replace context fields. A null value removes the field.
     *
     * @param  array<string, scalar|null>  $fields
     *
     * @throws InvalidArgumentException For a key outside KEYS.
     */
    public function add(array $fields): void
    {
        foreach ($fields as $key => $value) {
            if (! in_array($key, self::KEYS, true)) {
                throw new InvalidArgumentException("{$key} is not a log context key.");
            }

            if ($value === null) {
                unset($this->fields[$key]);

                continue;
            }

            $this->fields[$key] = $value;
        }
    }

    /**
     * @return array<string, scalar>
     */
    public function all(): array
    {
        return $this->fields;
    }

    /**
     * Capture the context so a nested scope can restore it afterwards.
     *
     * @return array<string, scalar>
     */
    public function snapshot(): array
    {
        return $this->fields;
    }

    /**
     * @param  array<string, scalar>  $snapshot
     */
    public function restore(array $snapshot): void
    {
        $this->fields = $snapshot;
    }

    public function reset(): void
    {
        $this->fields = [];
    }
}
