<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Shared\Clock\Clock;

/**
 * Checks that the CV named on an application is the user's own and remembers
 * it as the last one used, so the next application proposes it.
 */
final readonly class ChooseSentCv
{
    public function __construct(
        private CvRepository $cvs,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $current  the CV the application already names
     * @return string|null the CV to store
     *
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, ?string $cvId, ?string $current = null): ?string
    {
        if ($cvId === null || $cvId === '') {
            return null;
        }

        if ($cvId === $current) {
            return $cvId;
        }

        if ($this->cvs->find($userId, $cvId) === null) {
            throw new WorkflowRejected('That CV was not found.');
        }

        $this->cvs->markUsed($userId, $cvId, $this->clock->now()->toDateTimeImmutable());

        return $cvId;
    }
}
