<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\JobTag;
use App\Modules\Workflow\Domain\TagName;
use DateTimeImmutable;

/**
 * Persistence of the user's tags and their assignment to vacancies, scoped by
 * user.
 */
interface JobTagRepository
{
    /**
     * Puts the tag on the vacancy, creating the tag when the user has none of
     * that name. Putting a tag on a vacancy that already has it changes nothing.
     */
    public function attach(string $userId, string $clusterId, TagName $name, DateTimeImmutable $at): JobTag;

    /**
     * @return bool whether the user's tag was on the vacancy
     */
    public function detach(string $userId, string $clusterId, string $tagId): bool;

    /**
     * @return list<JobTag> by name
     */
    public function ofCluster(string $userId, string $clusterId): array;

    /**
     * Every tag name the user has, by name.
     *
     * @return list<string>
     */
    public function namesOfUser(string $userId): array;

    /**
     * @return list<array{clusterId: string, name: string}> by cluster id, then name
     */
    public function assignmentsOfUser(string $userId): array;

    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void;
}
