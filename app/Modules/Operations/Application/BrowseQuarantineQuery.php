<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Data\QuarantineInboxRow;
use App\Modules\Ingestion\Application\QuarantineInboxQuery;
use App\Modules\Operations\Application\Data\QuarantineBrowseResult;
use App\Modules\Operations\Application\Data\QuarantineRowView;
use App\Modules\Operations\Application\Data\QuarantineSourceCountView;
use App\Modules\Sources\Application\Contracts\SourceCatalog;

/**
 * Operations coordinator for browsing open quarantine entries across sources.
 */
final readonly class BrowseQuarantineQuery
{
    public const PER_PAGE = QuarantineInboxQuery::PER_PAGE;

    public function __construct(
        private QuarantineInboxQuery $inbox,
        private SourceCatalog $catalog,
    ) {}

    public function __invoke(?string $sourceCode = null, int $page = 1, int $perPage = self::PER_PAGE): QuarantineBrowseResult
    {
        $result = $this->inbox->page($sourceCode, $page, $perPage);

        $sources = [];

        foreach ($this->catalog->all() as $source) {
            $sources[] = new QuarantineSourceCountView(
                code: $source->code,
                name: $source->name,
                openCount: $result->openCountsBySourceCode[$source->code] ?? 0,
            );
        }

        $items = array_map(
            static fn (QuarantineInboxRow $row): QuarantineRowView => new QuarantineRowView(
                id: $row->item->id,
                sourceCode: $row->sourceCode,
                sourceName: $row->sourceName,
                runId: $row->item->runId,
                externalId: $row->item->externalId,
                url: $row->item->url,
                stage: $row->item->stage->value,
                failureCategory: $row->item->failureCategory,
                reasonCode: $row->item->reasonCode,
                message: $row->item->message,
                context: $row->item->context,
                occurrences: $row->item->occurrences,
                firstSeenAt: $row->item->firstSeenAt,
                lastSeenAt: $row->item->lastSeenAt,
            ),
            $result->items,
        );

        return new QuarantineBrowseResult(
            items: $items,
            page: $result->page,
            perPage: $result->perPage,
            hasMore: $result->hasMore,
            total: $result->total,
            totalOpen: $result->totalOpen,
            sources: $sources,
        );
    }
}
