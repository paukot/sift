<?php

namespace App\Modules\Operations\Presentation\Http;

use App\Modules\Operations\Application\Data\QuarantineBrowseResult;
use App\Modules\Operations\Application\Data\QuarantineRowView;
use App\Modules\Operations\Application\Data\QuarantineSourceCountView;
use App\Shared\Presentation\Pagination;
use DateTimeImmutable;
use DateTimeZone;

final class QuarantinePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function index(QuarantineBrowseResult $result, ?string $sourceCode): array
    {
        return [
            'selectedSource' => $sourceCode ?? '',
            'totalOpen' => $result->totalOpen,
            'sources' => array_map(
                static fn (QuarantineSourceCountView $source): array => [
                    'code' => $source->code,
                    'name' => $source->name,
                    'openCount' => $source->openCount,
                ],
                $result->sources,
            ),
            'records' => [
                'items' => array_map($this->row(...), $result->items),
                'pagination' => Pagination::numbered(
                    $result->page,
                    $result->perPage,
                    $result->total,
                    count($result->items),
                    Pagination::urls('operations.quarantine.index', ['source' => $sourceCode]),
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(QuarantineRowView $row): array
    {
        $contextPairs = [];

        foreach ($row->context as $key => $value) {
            if (is_scalar($value)) {
                $contextPairs[(string) $key] = (string) $value;
            }
        }

        return [
            'id' => $row->id,
            'sourceCode' => $row->sourceCode,
            'sourceName' => $row->sourceName,
            'runId' => $row->runId,
            'externalId' => $row->externalId,
            'url' => $row->url,
            'stage' => $row->stage,
            'failureCategory' => $row->failureCategory,
            'reasonCode' => $row->reasonCode,
            'message' => $row->message,
            'context' => $contextPairs,
            'occurrences' => $row->occurrences,
            'firstSeenAt' => $this->time($row->firstSeenAt),
            'lastSeenAt' => $this->time($row->lastSeenAt),
            'urls' => [
                'source' => $row->sourceCode !== 'unknown'
                    ? route('operations.sources.show', ['sourceCode' => $row->sourceCode], false)
                    : null,
                'discard' => route('operations.quarantine.discard', ['record' => $row->id], false),
            ],
        ];
    }

    private function time(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
