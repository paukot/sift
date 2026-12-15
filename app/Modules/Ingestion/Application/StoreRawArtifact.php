<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Modules\Ingestion\Application\Data\RawArtifactInput;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Policy gate for raw response retention (docs/09, section 3): stores a
 * gzipped raw body ONLY when `storeRawBody` is allowed AND `rawBodyRetentionDays`
 * is positive. Otherwise drops it without touching storage or the database.
 */
final readonly class StoreRawArtifact
{
    public function __construct(private RawArtifactStore $store) {}

    public function __invoke(RawArtifactInput $input, SourcePolicy $policy): ?string
    {
        $permissions = $policy->terms->permissions;
        $retentionDays = $policy->terms->rawBodyRetentionDays;

        if (! $permissions->storeRawBody || $retentionDays <= 0 || $input->rawBody === null || $input->rawBody === '') {
            return null;
        }

        return $this->store->store($input, $retentionDays);
    }
}
