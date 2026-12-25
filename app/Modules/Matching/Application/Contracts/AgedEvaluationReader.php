<?php

namespace App\Modules\Matching\Application\Contracts;

use DateTimeImmutable;

/**
 * Finds the evaluations that time alone has made out of date.
 */
interface AgedEvaluationReader
{
    /**
     * Current snapshots of live listings whose latest evaluation by the preset
     * version was made before the listing grew older than one of the limits. An
     * ineligible listing is left out: growing older never makes it eligible.
     *
     * @param  non-empty-list<int>  $limitDays  the ages in whole days that a rule still accepts
     * @return list<string> snapshot ids, sorted
     */
    public function snapshotsAgedPast(string $presetVersionId, array $limitDays, DateTimeImmutable $now): array;
}
