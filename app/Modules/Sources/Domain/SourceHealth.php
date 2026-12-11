<?php

namespace App\Modules\Sources\Domain;

/**
 * Operational health of a source as observed by its ingestion runs. It is not
 * the policy status: a source can be approved and in an incident, or blocked by
 * policy and never have run.
 */
enum SourceHealth: string
{
    case Unknown = 'unknown';
    case Healthy = 'healthy';
    case Degraded = 'degraded';
    case Incident = 'incident';
}
