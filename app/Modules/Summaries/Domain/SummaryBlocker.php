<?php

namespace App\Modules\Summaries\Domain;

/**
 * Why a listing may not be sent to the provider (docs/07, section 3, step 2).
 */
enum SummaryBlocker: string
{
    case UserDisabled = 'user_disabled';
    case ProviderNotConfigured = 'provider_not_configured';
    case SourceNotPermitted = 'source_not_permitted';
    case NoDescription = 'no_description';
    case SnapshotOutdated = 'snapshot_outdated';

    public function message(): string
    {
        return match ($this) {
            self::UserDisabled => 'AI summaries are switched off.',
            self::ProviderNotConfigured => 'No AI provider is configured.',
            self::SourceNotPermitted => 'This source’s policy does not permit sending its content to an AI provider.',
            self::NoDescription => 'No description is stored for this listing, so there is nothing to summarize.',
            self::SnapshotOutdated => 'The listing has changed or is gone.',
        };
    }
}
