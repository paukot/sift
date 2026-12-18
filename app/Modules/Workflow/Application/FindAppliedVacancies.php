<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\JobState;

/**
 * Which of the given vacancies the user has already applied to, so every place
 * that shows a vacancy's score can also say so. It reads only the user's own
 * workflow states.
 */
final readonly class FindAppliedVacancies
{
    public function __construct(private JobStateRepository $states) {}

    /**
     * @param  list<string>  $clusterIds
     * @return list<string> the cluster ids the user has applied to
     */
    public function __invoke(string $userId, array $clusterIds): array
    {
        if ($clusterIds === []) {
            return [];
        }

        return array_keys(array_filter(
            $this->states->ofClusters($userId, $clusterIds),
            static fn (JobState $state): bool => $state->hasApplied(),
        ));
    }
}
