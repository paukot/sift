<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;

/**
 * Owner action to dismiss an open quarantine entry with an optional note.
 */
final readonly class DiscardQuarantinedRecord
{
    private const MAX_NOTE_LENGTH = 500;

    public function __construct(
        private QuarantinedRecordRepository $records,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(string $recordId, ?string $note = null): bool
    {
        $cleanNote = $note === null ? null : mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH);
        $cleanNote = $cleanNote === '' ? null : $cleanNote;

        $discarded = $this->records->discard($recordId, $cleanNote, $this->clock->now()->toDateTimeImmutable());

        if ($discarded) {
            $this->logger->info('ingestion.quarantine.discarded', [
                'quarantine_id' => $recordId,
                'has_note' => $cleanNote !== null,
            ]);
        }

        return $discarded;
    }
}
