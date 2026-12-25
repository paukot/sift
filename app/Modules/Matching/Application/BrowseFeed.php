<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedView;
use App\Modules\Matching\Application\Data\FilterOption;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Matching\Domain\InvalidFeedCursor;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Domain\JobStatus;
use Closure;

/**
 * One page of the user's feed with the filter choices around it. The choices
 * for presets and statuses are the user's own, so a filter never offers a
 * value that cannot match.
 *
 * Dismissed and archived vacancies are out of the way: they are left out unless
 * the filter names a status, which is how the user gets to them and restores
 * them. The postings one company runs under one title share a row. Vacancies of blocked companies are left out unless the filter asks
 * for them.
 */
final readonly class BrowseFeed
{
    private const TECHNOLOGY_CHOICES = 20;

    private const CITY_CHOICES = 15;

    private const CONTRACT_CHOICES = 10;

    public function __construct(
        private FeedQuery $feed,
        private FeedReader $reader,
        private PresetRepository $presets,
        private SourceCatalog $sources,
        private TaxonomyTermLookup $terms,
        private BlockedEmployers $blocked,
        private DescribeFeedActions $actions,
        private DescribePostingFamilies $families,
    ) {}

    /**
     * @throws FeedCursorRejected when the cursor is not one the feed issued
     */
    public function __invoke(string $userId, FeedCriteria $criteria, ?string $cursor, int $limit = FeedQuery::DEFAULT_LIMIT): FeedView
    {
        $blockIds = $this->blocked->blockIdsByEmployerId($userId);

        if (! $criteria->showBlocked) {
            $criteria = $criteria->excludingEmployers(array_keys($blockIds));
        }

        if ($criteria->workflowStatuses === []) {
            $criteria = $criteria->withoutWorkflowStatuses(JobStatus::hiddenByDefault());
        }

        $criteria = $criteria->grouped();

        try {
            $page = ($this->feed)($userId, $criteria, $cursor, $limit);
        } catch (InvalidFeedCursor $invalid) {
            throw new FeedCursorRejected($invalid->getMessage(), previous: $invalid);
        }

        $families = ($this->families)($userId, $criteria, $page->items);
        $sources = $this->sources->all();
        $contractNames = [];

        foreach ($this->terms->termsOfType(TaxonomyType::Contract) as $term) {
            $contractNames[$term->code] = $term->displayName;
        }

        return new FeedView(
            page: $page,
            actions: ($this->actions)($userId, $page->items, $sources),
            presets: array_map(static fn (PresetSummary $preset): FilterOption => new FilterOption($preset->id, $preset->name), $this->presets->forOwner($userId)),
            sources: array_map(static fn (SourceOverview $source): FilterOption => new FilterOption($source->code, $source->name), $sources),
            seniorities: array_map(static fn (TermRef $term): FilterOption => new FilterOption($term->code, $term->displayName), $this->terms->termsOfType(TaxonomyType::Seniority)),
            statuses: array_map(static fn (string $status): FilterOption => new FilterOption($status, ucfirst($status)), $this->reader->workflowStatusesInUse($userId)),
            blockIdsByEmployerId: $blockIds,
            technologies: $this->choices($userId, 'technologies', self::TECHNOLOGY_CHOICES, $criteria->technologies, static fn (string $code): string => $code),
            cities: $this->choices($userId, 'cities', self::CITY_CHOICES, $criteria->cities, static fn (string $code): string => ucwords(str_replace('-', ' ', $code))),
            contractTypes: $this->choices($userId, 'contract_types', self::CONTRACT_CHOICES, $criteria->contractTypes, static fn (string $code): string => $contractNames[$code] ?? $code),
            employerName: $criteria->employerId === null ? null : $this->reader->employerName($userId, $criteria->employerId),
            postings: $families['postings'],
            appliedToSibling: $families['appliedToSibling'],
        );
    }

    /**
     * The most frequent values of the user's feed, plus any the filter already
     * names, so applying the form again never drops one.
     *
     * @param  'technologies'|'cities'|'contract_types'  $column
     * @param  list<string>  $selected
     * @param  Closure(string): string  $label
     * @return list<FilterOption>
     */
    private function choices(string $userId, string $column, int $limit, array $selected, Closure $label): array
    {
        $values = array_values(array_unique([...$this->reader->topValues($userId, $column, $limit), ...$selected]));

        return array_map(static fn (string $value): FilterOption => new FilterOption($value, $label($value)), $values);
    }
}
