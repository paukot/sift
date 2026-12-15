<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Modules\Ingestion\Application\Data\RawArtifactInput;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Shared\Clock\Clock;
use App\Shared\Http\UrlSanitizer;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final readonly class EloquentRawArtifactStore implements RawArtifactStore
{
    private const DISK = 'raw';

    public function __construct(
        private FilesystemFactory $filesystems,
        private Clock $clock,
    ) {}

    public function store(RawArtifactInput $input, int $retentionDays): string
    {
        if ($retentionDays <= 0 || $input->rawBody === null || $input->rawBody === '') {
            throw new InvalidArgumentException('Raw artifact storage requires a positive retention window and a non-empty body.');
        }

        $retrievedAt = $input->retrievedAt->setTimezone(new DateTimeZone('UTC'));
        $expiresAt = $retrievedAt->modify('+'.$retentionDays.' days');
        $contentHash = hash('sha256', $input->rawBody);
        $storageKey = sprintf(
            '%s/%s/%s/%s.gz',
            $input->sourceCode,
            $retrievedAt->format('Y'),
            $retrievedAt->format('m'),
            $contentHash,
        );

        $compressed = gzencode($input->rawBody, 6);

        if ($compressed === false) {
            throw new RuntimeException('Failed to gzip-compress the raw source body.');
        }

        $disk = $this->filesystems->disk(self::DISK);

        if (! $disk->exists($storageKey)) {
            $disk->put($storageKey, $compressed);
        }

        $sanitizedUrl = UrlSanitizer::withoutQuery($input->url) ?? '';
        $contentType = $input->contentType === null ? null : mb_substr(trim($input->contentType), 0, 128);
        $now = $this->clock->now();
        $id = (string) Str::uuid7();

        $record = new RawSourceRecord;
        $record->forceFill([
            'id' => $id,
            'source_id' => $input->sourceId,
            'ingestion_run_id' => $input->runId,
            'external_id' => $input->externalId === null ? null : mb_substr($input->externalId, 0, 255),
            'canonical_url' => mb_substr($sanitizedUrl, 0, 2048),
            'content_hash' => $contentHash,
            'content_type' => $contentType,
            'storage_key' => $storageKey,
            'byte_size' => strlen($input->rawBody),
            'http_meta' => [
                'status' => $input->httpStatus,
                'content_type' => $contentType,
                'final_url' => $sanitizedUrl,
                'retrieved_at' => $retrievedAt->format('Y-m-d\TH:i:s\Z'),
            ],
            'retrieved_at' => $retrievedAt,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ])->save();

        return $id;
    }

    public function pruneExpired(DateTimeImmutable $now): int
    {
        return $this->deleteMatching(
            RawSourceRecord::query()
                ->whereNull('deleted_at')
                ->where('expires_at', '<=', $now)
                ->get(),
            $now,
        );
    }

    public function purgeForSource(string $sourceId, DateTimeImmutable $now): int
    {
        return $this->deleteMatching(
            RawSourceRecord::query()
                ->where('source_id', $sourceId)
                ->whereNull('deleted_at')
                ->get(),
            $now,
        );
    }

    /**
     * @param  iterable<int, RawSourceRecord>  $records
     */
    private function deleteMatching(iterable $records, DateTimeImmutable $now): int
    {
        $disk = $this->filesystems->disk(self::DISK);
        $deleted = 0;

        foreach ($records as $record) {
            RawSourceRecord::query()->whereKey($record->id)->whereNull('deleted_at')->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

            $stillReferenced = RawSourceRecord::query()
                ->where('storage_key', $record->storage_key)
                ->whereNull('deleted_at')
                ->exists();

            if (! $stillReferenced && $disk->exists($record->storage_key)) {
                $disk->delete($record->storage_key);
            }

            $deleted++;
        }

        return $deleted;
    }
}
