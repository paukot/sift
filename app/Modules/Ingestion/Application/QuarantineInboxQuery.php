<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\QuarantinedItem;
use App\Modules\Ingestion\Application\Data\QuarantineInboxPage;
use App\Modules\Ingestion\Application\Data\QuarantineInboxRow;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * Paginated inbox of open quarantine records enriched with source codes and names,
 * plus per-source open counts for filtering.
 */
final readonly class QuarantineInboxQuery
{
    public const PER_PAGE = 50;

    public function __construct(
        private QuarantinedRecordRepository $records,
        private SourceCatalog $catalog,
    ) {}

    public function page(?string $sourceCode = null, int $page = 1, int $perPage = self::PER_PAGE): QuarantineInboxPage
    {
        $page = max(1, $page);
        $sources = $this->catalog->all();

        /** @var array<string, SourceOverview> $byId */
        $byId = [];
        /** @var array<string, SourceOverview> $byCode */
        $byCode = [];

        foreach ($sources as $source) {
            $byId[$source->id] = $source;
            $byCode[$source->code] = $source;
        }

        $openCountsById = $this->records->openCountsBySource(array_keys($byId));
        $openCountsByCode = [];
        $totalOpen = 0;

        foreach ($sources as $source) {
            $count = $openCountsById[$source->id] ?? 0;
            $openCountsByCode[$source->code] = $count;
            $totalOpen += $count;
        }

        $sourceId = null;

        if ($sourceCode !== null && $sourceCode !== '') {
            if (! isset($byCode[$sourceCode])) {
                return new QuarantineInboxPage(
                    items: [],
                    page: $page,
                    perPage: $perPage,
                    hasMore: false,
                    total: 0,
                    totalOpen: $totalOpen,
                    openCountsBySourceCode: $openCountsByCode,
                );
            }

            $sourceId = $byCode[$sourceCode]->id;
        }

        $rawPage = $this->records->openPage($sourceId, $page, $perPage);

        $rows = array_map(
            static function (QuarantinedItem $item) use ($byId): QuarantineInboxRow {
                $source = $byId[$item->sourceId] ?? null;

                return new QuarantineInboxRow(
                    item: $item,
                    sourceCode: $source->code ?? 'unknown',
                    sourceName: $source->name ?? 'Unknown source',
                );
            },
            $rawPage->items,
        );

        return new QuarantineInboxPage(
            items: $rows,
            page: $rawPage->page,
            perPage: $rawPage->perPage,
            hasMore: $rawPage->hasMore,
            total: $rawPage->total,
            totalOpen: $totalOpen,
            openCountsBySourceCode: $openCountsByCode,
        );
    }
}
