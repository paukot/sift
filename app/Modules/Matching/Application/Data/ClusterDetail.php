<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * One vacancy: every source listing of the cluster and what each of the
 * user's presets decided about it.
 */
final readonly class ClusterDetail
{
    /**
     * @param  list<ClusterMemberView>  $members  representative first, then live members, then removed ones
     * @param  list<PresetExplanation>  $explanations  by preset priority
     */
    public function __construct(
        public string $id,
        public bool $isClosed,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastActiveAt,
        public ?FeedItem $feedItem,
        public array $members,
        public array $explanations,
    ) {}

    public function representative(): ?ClusterMemberView
    {
        foreach ($this->members as $member) {
            if ($member->isRepresentative) {
                return $member;
            }
        }

        return null;
    }
}
