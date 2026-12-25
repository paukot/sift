<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\CompanyApplication;
use App\Modules\Matching\Application\Data\CompanyVacancy;
use App\Modules\Matching\Application\Data\PostingHistory;

/**
 * Reads what a company has going on. A company is every employer record whose
 * name differs only by legal form.
 */
interface CompanyActivityReader
{
    /**
     * Its open vacancies except the given one: those in the user's feed by
     * score, then the rest, newest first.
     *
     * @return array{total: int, vacancies: list<CompanyVacancy>}
     */
    public function openVacancies(string $userId, string $employerId, string $exceptClusterId, int $limit): array;

    /**
     * Every vacancy it has had under this title. Boards that list one vacancy
     * together count once.
     */
    public function postingHistory(string $employerId, string $normalizedTitle): PostingHistory;

    /**
     * The user's applications to its vacancies except the given one.
     *
     * @return list<CompanyApplication>
     */
    public function applications(string $userId, string $employerId, string $exceptClusterId): array;
}
