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

/**
 * One page of the user's feed with the filter choices around it. The choices
 * for presets and statuses are the user's own, so a filter never offers a
 * value that cannot match.
 *
 * Dismissed and archived vacancies are out of the way: they are left out unless
 * the filter names a status, which is how the user gets to them and restores
 * them. Vacancies of blocked companies are left out unless the filter asks
 * for them.
 */
final readonly class BrowseFeed
{
    public function __construct(
        private FeedQuery $feed,
        private FeedReader $reader,
        private PresetRepository $presets,
        private SourceCatalog $sources,
        private TaxonomyTermLookup $terms,
        private BlockedEmployers $blocked,
        private DescribeFeedActions $actions,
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

        try {
            $page = ($this->feed)($userId, $criteria->workflowStatuses === [] ? $criteria->withoutWorkflowStatuses(JobStatus::hiddenByDefault()) : $criteria, $cursor, $limit);
        } catch (InvalidFeedCursor $invalid) {
            throw new FeedCursorRejected($invalid->getMessage(), previous: $invalid);
        }

        $sources = $this->sources->all();

        return new FeedView(
            page: $page,
            actions: ($this->actions)($page->items, $sources),
            presets: array_map(static fn (PresetSummary $preset): FilterOption => new FilterOption($preset->id, $preset->name), $this->presets->forOwner($userId)),
            sources: array_map(static fn (SourceOverview $source): FilterOption => new FilterOption($source->code, $source->name), $sources),
            seniorities: array_map(static fn (TermRef $term): FilterOption => new FilterOption($term->code, $term->displayName), $this->terms->termsOfType(TaxonomyType::Seniority)),
            statuses: array_map(static fn (string $status): FilterOption => new FilterOption($status, ucfirst($status)), $this->reader->workflowStatusesInUse($userId)),
            blockIdsByEmployerId: $blockIds,
        );
    }
}
