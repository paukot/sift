<?php

namespace App\Modules\Operations\Application;

use App\Modules\Operations\Application\Data\ApplicationTrackingView;
use App\Modules\Operations\Application\Data\FilterOption;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;

/**
 * The stages and the date limit of the form that adds a listing's vacancy to
 * the user's applications.
 */
final readonly class DescribeApplicationTracking
{
    public function __construct(private Clock $clock) {}

    public function __invoke(): ApplicationTrackingView
    {
        return new ApplicationTrackingView(
            today: $this->clock->now()->format('Y-m-d'),
            stages: array_map(static fn (JobStatus $stage): FilterOption => new FilterOption($stage->value, $stage->label()), JobStatus::applicationStages()),
        );
    }
}
