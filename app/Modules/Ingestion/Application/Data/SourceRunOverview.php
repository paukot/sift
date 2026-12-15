<?php

namespace App\Modules\Ingestion\Application\Data;

final readonly class SourceRunOverview
{
    public function __construct(
        public SourceRunActivity $activity,
        public SourceRunMetrics $metrics,
    ) {}

    public static function empty(): self
    {
        return new self(
            activity: SourceRunActivity::none(),
            metrics: SourceRunMetrics::empty(),
        );
    }
}
