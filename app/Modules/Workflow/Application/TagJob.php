<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Data\JobTag;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Modules\Workflow\Domain\TagName;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Puts one of the user's tags on a vacancy, creating the tag on first use.
 * Tags are case-insensitive: "Remote" and "remote" are one tag. Tagging a
 * vacancy with a tag it already has changes nothing.
 */
final readonly class TagJob
{
    public const MAX_TAGS_PER_VACANCY = 10;

    public function __construct(
        private ClusterRepository $clusters,
        private JobTagRepository $tags,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, string $name): JobTag
    {
        try {
            $tagName = TagName::from($name);
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        if ($this->clusters->find($clusterId) === null) {
            throw new WorkflowItemNotFound('That vacancy was not found.');
        }

        $now = $this->clock->now()->toDateTimeImmutable();

        return DB::transaction(function () use ($userId, $clusterId, $tagName, $now): JobTag {
            $present = $this->tags->ofCluster($userId, $clusterId);

            foreach ($present as $tag) {
                if (mb_strtolower($tag->name) === $tagName->key) {
                    return $tag;
                }
            }

            if (count($present) >= self::MAX_TAGS_PER_VACANCY) {
                throw new WorkflowRejected('A vacancy can have at most '.self::MAX_TAGS_PER_VACANCY.' tags.');
            }

            return $this->tags->attach($userId, $clusterId, $tagName, $now);
        });
    }
}
