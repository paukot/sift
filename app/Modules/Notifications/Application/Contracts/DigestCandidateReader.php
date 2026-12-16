<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\DigestCandidate;
use DateTimeImmutable;

/**
 * Reads qualifying active clusters from the personal feed projection for scheduled digests.
 */
interface DigestCandidateReader
{
    /**
     * @param  list<string>  $excludedEmployerIds  employers that are neither counted nor listed
     * @return array{total: int, items: list<DigestCandidate>}
     */
    public function qualifyingSince(
        string $userId,
        ?string $rolePresetId,
        int $minScore,
        DateTimeImmutable $since,
        int $limit = 10,
        array $excludedEmployerIds = [],
    ): array;
}
