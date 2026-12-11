<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Domain\UnknownSource;
use DateTimeImmutable;

interface SourcePolicyRepository
{
    /**
     * The open (not yet closed) policy version of a source, or null when the
     * source is unknown or has no policy yet.
     */
    public function effectivePolicy(string $sourceCode): ?SourcePolicy;

    /**
     * Lock the source row for the rest of the transaction and return its open
     * policy version. Serialises concurrent publications.
     *
     * @throws UnknownSource
     */
    public function lockOpenPolicy(string $sourceCode): ?SourcePolicy;

    /**
     * Close a version by setting its effective_to. No other change is allowed.
     */
    public function closeOpenVersion(SourcePolicy $open, DateTimeImmutable $closedAt): void;

    /**
     * Insert the next version number for the source and refresh the source's
     * denormalised policy status.
     */
    public function insertNextVersion(string $sourceCode, SourcePolicyTerms $terms, DateTimeImmutable $effectiveFrom): SourcePolicy;
}
