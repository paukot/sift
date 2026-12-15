<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\DiscardQuarantinedRecord;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use Psr\Log\LoggerInterface;

/**
 * Owner action: discard an open quarantine entry with an audit log line.
 */
final readonly class DiscardQuarantinedItem
{
    public function __construct(
        private QuarantinedRecordRepository $records,
        private DiscardQuarantinedRecord $discard,
        private SourceCatalog $catalog,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws QuarantinedRecordNotFound
     */
    public function __invoke(string $recordId, string $note, string $actorId): bool
    {
        $item = $this->records->find($recordId) ?? throw QuarantinedRecordNotFound::withId($recordId);

        $discarded = ($this->discard)($recordId, $note);

        if ($discarded) {
            $sourceCode = null;

            foreach ($this->catalog->all() as $source) {
                if ($source->id === $item->sourceId) {
                    $sourceCode = $source->code;
                    break;
                }
            }

            $this->logger->info('operations.quarantine.discarded', [
                'quarantine_id' => $recordId,
                'source_code' => $sourceCode,
                'reason_code' => $item->reasonCode,
                'actor_id' => $actorId,
                'note_length' => mb_strlen(trim($note)),
            ]);
        }

        return $discarded;
    }
}
