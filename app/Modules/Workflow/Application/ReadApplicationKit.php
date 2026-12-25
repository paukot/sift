<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Contracts\SavedAnswerRepository;
use App\Modules\Workflow\Application\Data\ApplicationKit;
use App\Modules\Workflow\Application\Data\CvResult;

/**
 * Reads the user's CVs and saved answers, and how each CV did.
 */
final readonly class ReadApplicationKit
{
    public function __construct(
        private CvRepository $cvs,
        private SavedAnswerRepository $answers,
    ) {}

    public function __invoke(string $userId): ApplicationKit
    {
        return new ApplicationKit($this->cvs->allOfUser($userId), $this->answers->allOfUser($userId));
    }

    /**
     * @return list<CvResult>
     */
    public function results(string $userId): array
    {
        return $this->cvs->results($userId);
    }
}
