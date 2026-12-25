<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\KeptAdRepository;

/**
 * Gives every application without a copy of its ad one, while the text is still
 * stored. It covers the applications made before copies were kept, and is safe
 * to repeat.
 */
final readonly class KeepMissingAds
{
    public function __construct(
        private KeptAdRepository $ads,
        private KeepAd $keep,
    ) {}

    /**
     * @return int how many copies were stored
     */
    public function __invoke(): int
    {
        $kept = 0;

        foreach ($this->ads->applicationsWithout() as $application) {
            $kept += ($this->keep)($application['userId'], $application['clusterId'], $application['listingId'], onlyWithText: true) ? 1 : 0;
        }

        return $kept;
    }
}
