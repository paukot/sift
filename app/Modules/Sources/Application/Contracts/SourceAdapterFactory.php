<?php

namespace App\Modules\Sources\Application\Contracts;

/**
 * Builds the adapter of one source around the policy-bound client the registry
 * hands it. This is the only way an adapter obtains HTTP access.
 */
interface SourceAdapterFactory
{
    public function make(SourceHttpClient $client): SourceAdapter;
}
