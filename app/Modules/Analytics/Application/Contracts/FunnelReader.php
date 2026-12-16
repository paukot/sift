<?php

namespace App\Modules\Analytics\Application\Contracts;

/**
 * One user's own search, read from the current rows: the funnel is cumulative
 * personal history, so it needs no daily facts. It covers vacancies first seen
 * within [start, end).
 */
interface FunnelReader
{
    /**
     * @return list<array{
     *     preset: string, listings: int, vacancies: int, eligible: int, above_alert: int,
     *     seen: int, saved: int, applied: int, interviewing: int, offers: int, dismissed: int,
     *     median_hours_to_action: float|null
     * }>
     */
    public function presets(string $userId, string $start, string $end): array;

    /**
     * @return array<string, int> dismissal reason the user gave => vacancies, most frequent first
     */
    public function dismissalReasons(string $userId, string $start, string $end): array;

    /**
     * @return array<string, int> matching rule code => ineligible vacancies, most frequent first
     */
    public function exclusionReasons(string $userId, string $start, string $end): array;
}
