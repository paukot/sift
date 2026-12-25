<?php

namespace App\Modules\Matching\Presentation\Http;

use App\Modules\Matching\Application\Data\FeedBoard;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Application\Data\FeedRowActions;
use App\Modules\Matching\Application\Data\FeedSort;
use App\Modules\Matching\Application\Data\FeedView;
use App\Modules\Matching\Application\Data\FilterOption;
use App\Modules\Matching\Application\FeedQuery;
use App\Shared\Clock\Clock;
use App\Shared\Presentation\DisplayText;
use App\Shared\Presentation\Pagination;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The feed page props. Times are UTC ISO 8601 strings, the salary is the top of
 * the published range with its currency and period, and every filter value is
 * echoed back so the form always shows what the URL asked for.
 */
final readonly class FeedPresenter
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $query  the filters as they appear in the URL
     * @param  string|null  $cursor  the page the feed is on, so a vacancy opened from it can lead back to the same page
     * @return array<string, mixed>
     */
    public function index(FeedView $view, FeedCriteria $criteria, array $query, bool $hasCursor, ?DateTimeImmutable $seenUntil, int $perPage = FeedQuery::DEFAULT_LIMIT, ?string $cursor = null): array
    {
        $position = $cursor === null ? $query : [...$query, 'cursor' => $cursor];

        $urlFor = Pagination::urls('feed.index', $query);
        $sourceNames = [];

        foreach ($view->sources as $source) {
            $sourceNames[$source->value] = $source->label;
        }

        $seniorityNames = [];

        foreach ($view->seniorities as $seniority) {
            $seniorityNames[$seniority->value] = $seniority->label;
        }

        return [
            'filters' => [
                'preset' => $criteria->presetId ?? '',
                'minScore' => $criteria->minScore === null ? '' : (string) $criteria->minScore,
                'status' => $criteria->workflowStatuses,
                'source' => $criteria->sourceCode ?? '',
                'workMode' => $criteria->workModes,
                'seniority' => $criteria->seniorityCodes,
                'salary' => $criteria->hasSalary === null ? '' : ($criteria->hasSalary ? '1' : '0'),
                'q' => $criteria->text ?? '',
                'closed' => $criteria->includeClosed,
                'expired' => $criteria->includeExpired,
                'showBlocked' => $criteria->showBlocked,
                'technology' => $criteria->technologies,
                'city' => $criteria->cities,
                'contract' => $criteria->contractTypes,
                'employer' => $criteria->employerId ?? '',
                'employerName' => $view->employerName,
                'onlyNew' => $criteria->onlyNew,
                'onlyChanged' => $criteria->onlyChanged,
                'sort' => $criteria->sort->value,
            ],
            'options' => [
                'presets' => array_map($this->option(...), $view->presets),
                'sources' => array_map($this->option(...), $view->sources),
                'seniorities' => array_map($this->option(...), $view->seniorities),
                'technologies' => array_map($this->option(...), $view->technologies),
                'cities' => array_map($this->option(...), $view->cities),
                'contractTypes' => array_map($this->option(...), $view->contractTypes),
                'statuses' => array_map($this->option(...), $view->statuses),
                'workModes' => [
                    ['value' => 'remote', 'label' => 'Remote'],
                    ['value' => 'hybrid', 'label' => 'Hybrid'],
                    ['value' => 'onsite', 'label' => 'On-site'],
                ],
                'sorts' => array_map(
                    static fn (FeedSort $sort): array => ['value' => $sort->value, 'label' => $sort->label()],
                    FeedSort::cases(),
                ),
                'salaryPresence' => [
                    ['value' => '1', 'label' => 'Has published salary'],
                    ['value' => '0', 'label' => 'Salary not published'],
                ],
            ],
            'items' => array_map(
                fn (FeedItem $item): array => $this->item($item, $sourceNames, $seniorityNames, $view->blockIdsByEmployerId, $query, $position)
                    + $this->quickActions($item, $view->actions[$item->clusterId] ?? null)
                    + $this->sinceLastVisit($item, $seenUntil)
                    + $this->family($item, $view, $position),
                $view->page->items,
            ),
            // The server's date, which is also what an application date is checked against.
            'today' => $this->clock->now()->format('Y-m-d'),
            'pagination' => Pagination::cursor(
                $perPage,
                count($view->page->items),
                $hasCursor ? $urlFor(['cursor' => null]) : null,
                null,
                $view->page->nextCursor === null ? null : $urlFor(['cursor' => $view->page->nextCursor]),
                $urlFor,
            ),
            'urls' => [
                'feed' => route('feed.index', absolute: false),
                'withoutEmployer' => route('feed.index', array_diff_key($query, ['employer' => true]), absolute: false),
                'bulk' => route('workflow.bulk', absolute: false),
                'exportCsv' => route('feed.export', [...$query, 'format' => 'csv'], absolute: false),
                'exportJson' => route('feed.export', [...$query, 'format' => 'json'], absolute: false),
            ],
        ];
    }

    /**
     * Every level the vacancy is open to, by name ("Mid, Senior").
     *
     * @param  array<string, string>  $seniorityNames
     */
    private function seniority(FeedItem $item, array $seniorityNames): ?string
    {
        $codes = $item->seniorityCodes !== [] ? $item->seniorityCodes : array_filter([$item->seniorityCode]);

        return $codes === [] ? null : implode(', ', array_map(static fn (string $code): string => $seniorityNames[$code] ?? $code, $codes));
    }

    /**
     * @param  array<string, string>  $sourceNames
     * @param  array<string, string>  $seniorityNames
     * @param  array<string, string>  $blockIds
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $position  the feed's filters and page, for the way back from the vacancy
     * @return array<string, mixed>
     */
    private function item(FeedItem $item, array $sourceNames, array $seniorityNames, array $blockIds, array $query, array $position): array
    {
        $blockId = $item->employerId === null ? null : ($blockIds[$item->employerId] ?? null);

        return [
            'clusterId' => $item->clusterId,
            'title' => $item->title,
            'employerName' => $item->employerName,
            'employerId' => $item->employerId,
            'block' => $blockId === null ? null : ['unblockUrl' => route('settings.blocked-companies.destroy', $blockId, absolute: false)],
            'score' => $item->score,
            'presetName' => $item->presetName,
            'isClosed' => ! $item->clusterActive,
            'workflowStatus' => $item->workflowStatus,
            'workMode' => $item->workMode,
            'workModes' => $item->workModes !== [] ? $item->workModes : array_filter([$item->workMode]),
            'seniority' => $this->seniority($item, $seniorityNames),
            'sourceCount' => $item->sourceCount,
            'sources' => array_map(static fn (string $code): string => $sourceNames[$code] ?? $code, $item->sourceCodes),
            'salary' => $this->salary($item),
            'technologies' => $item->technologies,
            'publishedAt' => $this->time($item->publishedAt),
            'firstSeenAt' => $this->time($item->firstSeenAt),
            'materialChangeAt' => $this->time($item->materialChangeAt),
            'openUntil' => $item->clusterActive ? $this->time($item->openUntil) : null,
            'isExpired' => $item->clusterActive && $item->openUntil !== null && $item->openUntil <= $this->clock->now(),
            'urls' => [
                'show' => $this->showUrl($item, $position),
                'status' => route('workflow.status', $item->clusterId, absolute: false),
                // The same filters, narrowed to this employer.
                'employer' => $item->employerId === null ? null : route('feed.index', [...$query, 'employer' => $item->employerId], absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function quickActions(FeedItem $item, ?FeedRowActions $actions): array
    {
        return [
            'moves' => $actions === null ? [] : $actions->moves,
            'boards' => array_map(static fn (FeedBoard $board): array => [
                'listingId' => $board->listingId,
                'sourceName' => $board->sourceName,
                'isLive' => $board->isLive,
            ], $actions === null ? [] : $actions->boards),
            'representativeListingId' => $item->representativeListingId,
            'applied' => $actions?->appliedOn === null ? null : ['on' => $actions->appliedOn, 'via' => $actions->appliedVia],
            'isApplied' => $actions?->isApplied === true,
            'board' => $actions?->url === null || DisplayText::safeUrl($actions->url) === null
                ? null
                : ['url' => $actions->url, 'name' => $actions->boardName],
        ];
    }

    /**
     * The other postings the row stands for, and whether the user has already
     * applied to one of the same job.
     *
     * @param  array<string, mixed>  $position
     * @return array{postings: list<array<string, mixed>>, appliedToSibling: string|null}
     */
    private function family(FeedItem $item, FeedView $view, array $position): array
    {
        $others = array_values(array_filter(
            $view->postings[$item->familyKey] ?? [],
            static fn (FeedItem $posting): bool => $posting->clusterId !== $item->clusterId,
        ));

        return [
            'postings' => array_map(fn (FeedItem $posting): array => [
                'clusterId' => $posting->clusterId,
                'cities' => array_map(DisplayText::city(...), $posting->cities),
                'workMode' => $posting->workMode,
                'publishedAt' => $this->time($posting->publishedAt),
                'firstSeenAt' => $this->time($posting->firstSeenAt),
                'workflowStatus' => $posting->workflowStatus,
                'score' => $posting->score,
                'url' => $this->showUrl($posting, $position),
            ], $others),
            'appliedToSibling' => $view->appliedToSibling[$item->clusterId] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function showUrl(FeedItem $item, array $position): string
    {
        return route('clusters.show', ['cluster' => $item->clusterId, ...($position === [] ? [] : ['feed' => http_build_query($position)])], absolute: false);
    }

    /**
     * Nothing is marked on a first visit: there is no earlier one to compare with.
     *
     * @return array{isNew: bool, isChanged: bool}
     */
    private function sinceLastVisit(FeedItem $item, ?DateTimeImmutable $since): array
    {
        return [
            'isNew' => $since !== null && $item->firstSeenAt > $since,
            'isChanged' => $since !== null && $item->materialChangeAt !== null && $item->materialChangeAt > $since,
        ];
    }

    /**
     * The feed row keeps only the top of the range, so it says so; the tax
     * basis and contract are on the detail page.
     */
    private function salary(FeedItem $item): ?string
    {
        if (! $item->hasSalary || $item->salaryMaxMinor === null || $item->salaryCurrency === null) {
            return $item->hasSalary ? 'Salary published' : null;
        }

        return 'up to '.DisplayText::amount($item->salaryMaxMinor).' '.$item->salaryCurrency.' / '.DisplayText::period($item->salaryPeriod ?? 'unknown');
    }

    /**
     * @return array{value: string, label: string}
     */
    private function option(FilterOption $option): array
    {
        return ['value' => $option->value, 'label' => $option->label];
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
