<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\NewIngestionError;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Shared\Clock\Clock;
use App\Shared\Http\UrlSanitizer;
use App\Shared\Observability\RedactSensitiveData;
use Throwable;

/**
 * Stores one classified failure of a run. Messages and context are scrubbed
 * of secrets, stripped of control characters and bounded in size, and unknown
 * exceptions are stored by class only, because their text may echo data.
 */
final readonly class RecordIngestionError
{
    public const UNEXPECTED_CATEGORY = 'unexpected';

    private const MAX_MESSAGE_LENGTH = 500;

    private const MAX_REFERENCE_LENGTH = 255;

    public function __construct(
        private IngestionRunRepository $runs,
        private Clock $clock,
        private RedactSensitiveData $redactor,
    ) {}

    /**
     * @param  array<array-key, mixed>  $context
     */
    public function __invoke(
        string $runId,
        string $failureCategory,
        string $code,
        string $message,
        bool $retryable,
        ?string $listingReference = null,
        array $context = [],
    ): void {
        $this->runs->recordError(new NewIngestionError(
            runId: $runId,
            failureCategory: $failureCategory,
            code: mb_substr($code, 0, 64),
            message: $this->sanitize($message),
            retryable: $retryable,
            occurredAt: $this->clock->now()->toDateTimeImmutable(),
            listingReference: $listingReference === null ? null : mb_substr($listingReference, 0, self::MAX_REFERENCE_LENGTH),
            context: $this->redactor->redactContext($context),
        ));
    }

    public function fromFailure(string $runId, SourceFailure $failure, ?string $listingReference = null): void
    {
        $this($runId, $failure->category()->value, $failure->reasonCode ?? $failure->category()->value, $failure->getMessage(), $failure->isRetryable(), $listingReference);
    }

    public function fromUnexpected(string $runId, Throwable $error): void
    {
        $this($runId, self::UNEXPECTED_CATEGORY, 'unexpected_error', 'An unexpected '.$error::class.' stopped the run.', false);
    }

    private function sanitize(string $message): string
    {
        $scrubbed = UrlSanitizer::stripUrlsQueryStrings($this->redactor->scrub($message));
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $scrubbed));

        return mb_strlen($clean) > self::MAX_MESSAGE_LENGTH ? mb_substr($clean, 0, self::MAX_MESSAGE_LENGTH - 1).'…' : $clean;
    }
}
