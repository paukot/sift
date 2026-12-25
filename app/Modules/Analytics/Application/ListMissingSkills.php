<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Application\Reports\ReportLabels;
use App\Modules\Analytics\Domain\ReportSection;
use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * The skills that jobs in the user's feed require and the preset that selected
 * them does not name: worth learning, or missing from the preset. Read from the
 * feed as it is now, so no range or filter of the dashboards applies. Shown
 * with the roles and skills dashboard only.
 */
final readonly class ListMissingSkills
{
    private const SKILLS_PER_PRESET = 10;

    public function __construct(
        private FeedReader $feed,
        private BlockedEmployers $blocked,
        private ReportLabels $labels,
    ) {}

    /**
     * @return list<array{presetId: string, presetName: string, jobs: int, skills: list<array{code: string, name: string, jobs: int}>}>|null the preset with most jobs first, null on another dashboard
     */
    public function __invoke(string $userId, ReportSection $section): ?array
    {
        if ($section !== ReportSection::Demand) {
            return null;
        }

        $criteria = (new FeedCriteria)
            ->excludingEmployers(array_keys($this->blocked->blockIdsByEmployerId($userId)))
            ->withoutWorkflowStatuses(JobStatus::hiddenByDefault())
            ->grouped();

        return array_map(fn (array $preset): array => [
            ...$preset,
            'skills' => array_map(
                fn (array $skill): array => ['code' => $skill['code'], 'name' => $this->labels->technology($skill['code']), 'jobs' => $skill['jobs']],
                array_slice($preset['skills'], 0, self::SKILLS_PER_PRESET),
            ),
        ], $this->feed->missingSkills($userId, $criteria));
    }
}
