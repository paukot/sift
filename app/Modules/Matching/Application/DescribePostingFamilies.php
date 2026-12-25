<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;

/**
 * What a page of the grouped feed says about repeated postings: the postings
 * behind each row, and whether the user already applied to another posting of
 * the same job, read for the whole page at once.
 */
final readonly class DescribePostingFamilies
{
    public function __construct(
        private FeedReader $feed,
        private JobStateRepository $states,
    ) {}

    /**
     * @param  FeedCriteria  $criteria  the filters of the page
     * @param  list<FeedItem>  $items
     * @return array{postings: array<string, list<FeedItem>>, appliedToSibling: array<string, string>} by family key, and the day as Y-m-d by cluster id
     */
    public function __invoke(string $userId, FeedCriteria $criteria, array $items): array
    {
        $shared = array_filter($items, static fn (FeedItem $item): bool => $item->postings > 1);
        $keyByCluster = $this->feed->familyKeysByCluster($userId, $this->keys($items));
        $appliedByFamily = [];

        foreach ($this->states->ofClusters($userId, array_keys($keyByCluster)) as $clusterId => $state) {
            if ($state->appliedAt !== null) {
                $appliedByFamily[$keyByCluster[$clusterId]][$clusterId] = $state->appliedAt->format('Y-m-d');
            }
        }

        $appliedToSibling = [];

        foreach ($items as $item) {
            $elsewhere = array_diff_key($appliedByFamily[$item->familyKey] ?? [], [$item->clusterId => true]);

            if ($elsewhere !== []) {
                $appliedToSibling[$item->clusterId] = max($elsewhere);
            }
        }

        return [
            'postings' => $this->feed->postings($userId, $criteria, $this->keys($shared)),
            'appliedToSibling' => $appliedToSibling,
        ];
    }

    /**
     * @param  array<FeedItem>  $items
     * @return list<string>
     */
    private function keys(array $items): array
    {
        return array_values(array_unique(array_map(static fn (FeedItem $item): string => $item->familyKey, $items)));
    }
}
