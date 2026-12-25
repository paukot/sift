<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Domain\FeedCursor;

/**
 * Reads the personal feed in its stable order.
 */
interface FeedReader
{
    /**
     * Up to `$limit` items of the user's feed that match the criteria, in feed
     * order, strictly after the cursor when one is given.
     *
     * @return list<FeedItem>
     */
    public function after(string $userId, FeedCriteria $criteria, ?FeedCursor $cursor, int $limit): array;

    /**
     * How many items of the user's feed match the criteria. Grouped criteria
     * count a family of postings once.
     */
    public function count(string $userId, FeedCriteria $criteria): int;

    /**
     * Every posting of the given families that matches the criteria, in feed
     * order.
     *
     * @param  list<string>  $familyKeys
     * @return array<string, list<FeedItem>> by family key
     */
    public function postings(string $userId, FeedCriteria $criteria, array $familyKeys): array;

    /**
     * Every vacancy of the user's feed in the given families, whatever its
     * state.
     *
     * @param  list<string>  $familyKeys
     * @return array<string, string> family key by cluster id
     */
    public function familyKeysByCluster(string $userId, array $familyKeys): array;

    /**
     * How many open clusters of the user's feed each preset currently
     * represents, by preset id. A preset without a match is left out.
     *
     * @return array<string, int>
     */
    public function matchCountsByPreset(string $userId): array;

    /**
     * The user's feed row for one cluster, if the cluster is in the feed.
     */
    public function find(string $userId, string $clusterId): ?FeedItem;

    /**
     * The workflow statuses that at least one row of the user's feed has, so a
     * filter offers only values that can match.
     *
     * @return list<string> sorted
     */
    public function workflowStatusesInUse(string $userId): array;

    /**
     * The user's feed items with this title, ignoring case and doubled spaces.
     *
     * @return list<FeedItem> newest first, at most twenty
     */
    public function titled(string $userId, string $title): array;

    /**
     * The values the user's open vacancies list most often, most frequent first.
     *
     * @param  'technologies'|'cities'|'contract_types'  $column
     * @return list<string>
     */
    public function topValues(string $userId, string $column, int $limit): array;

    /**
     * The name of an employer as the user's feed shows it, when it is there.
     */
    public function employerName(string $userId, string $employerId): ?string;

    /**
     * For each preset that represents matching items: how many it represents,
     * and the skills they require that the preset does not name, by how many of
     * them require each.
     *
     * @return list<array{presetId: string, presetName: string, jobs: int, skills: list<array{code: string, jobs: int}>}> most items first
     */
    public function missingSkills(string $userId, FeedCriteria $criteria): array;
}
