<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * One vacancy: every source listing of the cluster and what each of the
 * user's presets decided about it, with the user's own private workflow of it.
 */
final readonly class ClusterDetail
{
    /**
     * @param  list<ClusterMemberView>  $members  representative first, then live members, then removed ones
     * @param  list<PresetExplanation>  $explanations  by preset priority
     * @param  array<string, mixed>  $workflow  the user's status, dates, moves, timeline, notes and tags, as plain values
     * @param  array<string, array<string, mixed>>  $summaries  AI panel by listing id, as plain values; empty while the user has AI off
     * @param  array<string, string>  $blockIdsByEmployerId  the user's blocked employers
     */
    public function __construct(
        public string $id,
        public bool $isClosed,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastActiveAt,
        public ?FeedItem $feedItem,
        public array $members,
        public array $explanations,
        public array $workflow,
        public array $summaries = [],
        public array $blockIdsByEmployerId = [],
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
