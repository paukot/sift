<?php

namespace App\Modules\Summaries\Application\Listeners;

use App\Modules\Listings\Domain\ListingTextPurged;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;

/**
 * Output derived from deleted source text is deleted with it (docs/05, section
 * 13).
 */
final readonly class DeleteSummariesOnTextPurge
{
    public function __construct(private SummaryRepository $summaries) {}

    public function handle(ListingTextPurged $event): void
    {
        $this->summaries->deleteForSource($event->sourceId);
    }
}
