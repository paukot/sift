<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\QuarantineEntry;
use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Shared\Clock\Clock;
use App\Shared\Http\UrlSanitizer;
use App\Shared\Observability\RedactSensitiveData;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Isolates invalid, rejected or unparseable records so a single broken offer
 * or changed selector does not stall the rest of the run (docs/04, section 9).
 *
 * Strips URL query strings/credentials, redacts sensitive keys and rejects
 * large text blobs so source descriptions, HTML bodies and personal data never
 * enter the quarantine context.
 */
final readonly class QuarantineRecord
{
    private const MAX_CODE_LENGTH = 64;

    private const MAX_CONTEXT_STRING_LENGTH = 200;

    private const FORBIDDEN_CONTEXT_KEYS = '/body|html|description|email|phone|recruiter|contact_name|person_name|full_name|personal|token|secret|cookie|authorization|password|prompt/i';

    public function __construct(
        private QuarantinedRecordRepository $records,
        private FailureClassifier $classifier,
        private RedactSensitiveData $redactor,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function fromThrowable(
        string $sourceId,
        string $runId,
        QuarantineStage $stage,
        Throwable $error,
        ?string $externalId = null,
        ?string $url = null,
        array $context = [],
        ?string $contentHash = null,
        ?string $rawRecordId = null,
    ): string {
        $disposition = $this->classifier->classify($error);

        return $this(new QuarantineEntry(
            sourceId: $sourceId,
            runId: $runId,
            externalId: $externalId,
            url: $url,
            stage: $stage,
            failureCategory: $disposition->category,
            reasonCode: $disposition->code,
            message: $disposition->sanitizedMessage,
            context: [...$disposition->context, ...$context],
            contentHash: $contentHash,
            rawRecordId: $rawRecordId,
        ));
    }

    public function __invoke(QuarantineEntry $entry): string
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        $sanitized = new QuarantineEntry(
            sourceId: $entry->sourceId,
            runId: $entry->runId,
            externalId: $entry->externalId === null ? null : mb_substr(trim($entry->externalId), 0, 255),
            url: UrlSanitizer::withoutQuery($entry->url),
            stage: $entry->stage,
            failureCategory: mb_substr($entry->failureCategory, 0, 40),
            reasonCode: mb_substr($entry->reasonCode, 0, self::MAX_CODE_LENGTH),
            message: $this->classifier->sanitize($entry->message),
            context: $this->sanitizeContext($entry->context),
            contentHash: $entry->contentHash,
            rawRecordId: $entry->rawRecordId,
        );

        $id = $this->records->record($sanitized, $now);

        $this->logger->warning('ingestion.record.quarantined', [
            'quarantine_id' => $id,
            'stage' => $sanitized->stage->value,
            'failure_category' => $sanitized->failureCategory,
            'reason_code' => $sanitized->reasonCode,
            'external_id' => $sanitized->externalId,
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $redacted = $this->redactor->redactContext($context);
        $safe = [];

        foreach ($redacted as $key => $value) {
            if (! is_string($key) || preg_match(self::FORBIDDEN_CONTEXT_KEYS, $key) === 1) {
                continue;
            }

            $clean = $this->sanitizeValue($value);

            if ($clean !== null) {
                $safe[$key] = $clean;
            }
        }

        return $safe;
    }

    private function sanitizeValue(mixed $value): mixed
    {
        if (is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $cleaned = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', UrlSanitizer::stripUrlsQueryStrings($value)));

            return mb_strlen($cleaned) > self::MAX_CONTEXT_STRING_LENGTH
                ? mb_substr($cleaned, 0, self::MAX_CONTEXT_STRING_LENGTH - 1).'…'
                : $cleaned;
        }

        if (is_array($value)) {
            $items = [];

            foreach (array_slice($value, 0, 20, true) as $k => $v) {
                if (is_string($k) && preg_match(self::FORBIDDEN_CONTEXT_KEYS, $k) === 1) {
                    continue;
                }

                $sanitized = $this->sanitizeValue($v);

                if ($sanitized !== null) {
                    $items[$k] = $sanitized;
                }
            }

            return $items;
        }

        return null;
    }
}
