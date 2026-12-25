<?php

namespace App\Modules\Matching\Domain;

/**
 * The postings one company runs under one title: a job opened in several
 * cities, or posted again every few weeks. They stay separate vacancies; the
 * feed only shows them as one row.
 *
 * A vacancy without an employer or title is a family of its own, and so is one
 * from a recruitment agency, whose equal titles are jobs at different clients.
 */
final class PostingFamily
{
    public static function key(string $clusterId, ?string $employerMatchName, ?string $normalizedTitle, ?bool $isAgency): string
    {
        if ($employerMatchName === null || $employerMatchName === '' || $normalizedTitle === null || $normalizedTitle === '' || $isAgency === true) {
            return hash('sha256', 'cluster|'.$clusterId);
        }

        return hash('sha256', 'posting|'.$employerMatchName.'|'.$normalizedTitle);
    }
}
