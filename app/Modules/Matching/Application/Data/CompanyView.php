<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What Sift knows about the company behind a vacancy, apart from that vacancy.
 */
final readonly class CompanyView
{
    /**
     * @param  list<CompanyVacancy>  $openVacancies  the best for the user first, at most a handful
     * @param  int  $openCount  how many other vacancies are open in all
     * @param  list<CompanyApplication>  $applications  the user's own, latest first
     */
    public function __construct(
        public array $openVacancies,
        public int $openCount,
        public PostingHistory $history,
        public array $applications,
    ) {}
}
