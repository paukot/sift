<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use App\Modules\Matching\Application\Contracts\FeedVisits;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * The filtered personal feed as rows to download (docs/08, section 9). It holds
 * only what each vacancy's source policy allows: never a description or raw
 * content, a metadata field only when the policy allows it, and nothing at all
 * from a source whose policy is suspended or revoked. Private notes belong to
 * the workflow export, not to this one.
 */
final readonly class ExportFeed
{
    public const MAXIMUM_ROWS = 5000;

    public const COLUMNS = [
        ['key' => 'title', 'label' => 'Title'],
        ['key' => 'employer', 'label' => 'Employer'],
        ['key' => 'url', 'label' => 'Link'],
        ['key' => 'source', 'label' => 'Source'],
        ['key' => 'also_on', 'label' => 'All sources'],
        ['key' => 'preset', 'label' => 'Preset'],
        ['key' => 'score', 'label' => 'Score'],
        ['key' => 'status', 'label' => 'Status'],
        ['key' => 'role', 'label' => 'Role'],
        ['key' => 'seniority', 'label' => 'Seniority'],
        ['key' => 'work_mode', 'label' => 'Work mode'],
        ['key' => 'salary_up_to', 'label' => 'Stated salary up to'],
        ['key' => 'salary_currency', 'label' => 'Currency'],
        ['key' => 'salary_period', 'label' => 'Per'],
        ['key' => 'technologies', 'label' => 'Technologies'],
        ['key' => 'published_at', 'label' => 'Published'],
        ['key' => 'first_seen_at', 'label' => 'First seen'],
    ];

    public function __construct(
        private FeedQuery $feed,
        private FeedLinkReader $links,
        private SourceCatalog $sources,
        private BlockedEmployers $blocked,
        private FeedVisits $visits,
    ) {}

    /**
     * @return list<array<string, int|float|string|null>>
     */
    public function __invoke(string $userId, FeedCriteria $criteria): array
    {
        if ($criteria->workflowStatuses === []) {
            $criteria = $criteria->withoutWorkflowStatuses(JobStatus::hiddenByDefault());
        }

        // A download measures "new" and "changed" from the same visit as the page it was asked for on.
        $criteria = $criteria->since($this->visits->find($userId)->previousVisitedAt);

        if (! $criteria->showBlocked) {
            $criteria = $criteria->excludingEmployers(array_keys($this->blocked->blockIdsByEmployerId($userId)));
        }

        $policies = [];
        $names = [];

        foreach ($this->sources->all() as $source) {
            $policies[$source->code] = $source->policy;
            $names[$source->code] = $source->name;
        }

        $rows = [];
        $cursor = null;

        do {
            $page = ($this->feed)($userId, $criteria, $cursor, FeedQuery::MAX_LIMIT);
            $links = $this->links->links(array_map(static fn (FeedItem $item): string => $item->representativeListingId, $page->items));

            foreach ($page->items as $item) {
                $link = $links[$item->representativeListingId] ?? null;
                $policy = $link === null ? null : ($policies[$link['source']] ?? null);

                if ($link === null || $policy === null || ! $this->mayBeExported($policy)) {
                    continue;
                }

                $rows[] = $this->row($item, $policy, $link['url'], $names[$link['source']] ?? $link['source'], $names);
            }

            $cursor = $page->nextCursor;
        } while ($cursor !== null && count($rows) < self::MAXIMUM_ROWS);

        return array_slice($rows, 0, self::MAXIMUM_ROWS);
    }

    private function mayBeExported(SourcePolicy $policy): bool
    {
        return ! in_array($policy->terms->status, [SourcePolicyStatus::Suspended, SourcePolicyStatus::Revoked], true);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, int|float|string|null>
     */
    private function row(FeedItem $item, SourcePolicy $policy, string $url, string $source, array $names): array
    {
        $allows = $policy->terms->permissions->allowsMetadata(...);
        $salary = $allows('salary') && $item->salaryMaxMinor !== null;

        return [
            'title' => $allows('title') ? $item->title : null,
            'employer' => $allows('employer') ? $item->employerName : null,
            'url' => $allows('url') ? $url : null,
            'source' => $source,
            'also_on' => implode(', ', array_map(static fn (string $code): string => $names[$code] ?? $code, $item->sourceCodes)),
            'preset' => $item->presetName,
            'score' => $item->score,
            'status' => $item->workflowStatus,
            'role' => $item->roleCode,
            'seniority' => $item->seniorityCode,
            'work_mode' => $item->workMode,
            'salary_up_to' => $salary ? $item->salaryMaxMinor / 100 : null,
            'salary_currency' => $salary ? $item->salaryCurrency : null,
            'salary_period' => $salary ? $item->salaryPeriod : null,
            'technologies' => $allows('technologies') ? implode(', ', $item->technologies) : null,
            'published_at' => $allows('published_at') ? $item->publishedAt?->format(DATE_ATOM) : null,
            'first_seen_at' => $item->firstSeenAt->format(DATE_ATOM),
        ];
    }
}
