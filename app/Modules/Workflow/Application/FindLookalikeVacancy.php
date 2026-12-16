<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Workflow\Application\Data\LookalikeVacancy;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * Before a hand-entered application is saved: is this a vacancy the user's feed
 * already holds and has not been marked as applied to? The titles have to be
 * the same and one company name has to start with the other, so "Acme" finds
 * "Acme Sp. z o.o.". It only points; nothing is linked.
 */
final readonly class FindLookalikeVacancy
{
    public function __construct(private FeedReader $feed) {}

    public function __invoke(string $userId, string $company, string $title): ?LookalikeVacancy
    {
        $company = $this->folded($company);
        $title = $this->folded($title);

        if ($company === '' || $title === '') {
            return null;
        }

        $marked = array_map(static fn (JobStatus $stage): string => $stage->value, JobStatus::applicationStages());

        foreach ($this->feed->titled($userId, $title) as $item) {
            $employer = $this->folded($item->employerName ?? '');

            if ($employer !== '' && (str_starts_with($employer, $company) || str_starts_with($company, $employer)) && ! in_array($item->workflowStatus, $marked, true)) {
                return new LookalikeVacancy($item->clusterId, $item->title, $item->employerName ?? '');
            }
        }

        return null;
    }

    private function folded(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }
}
