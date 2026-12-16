<?php

namespace App\Modules\Notifications\Domain;

/**
 * One qualifying cluster summarized inside an hourly batch or daily digest.
 */
final readonly class RenderedDigestItem
{
    /**
     * @param  list<RenderedSourceLink>  $sourceLinks
     */
    public function __construct(
        public int $score,
        public string $presetName,
        public string $title,
        public string $employer,
        public string $salaryContext,
        public array $sourceLinks,
        public string $appClusterUrl,
    ) {}
}
