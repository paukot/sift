<?php

namespace App\Modules\Summaries\Domain;

use LogicException;

/**
 * Raised when the application asks for a summary provider while the fake one
 * is disabled and no real provider is bound.
 */
final class SummaryProviderNotConfigured extends LogicException
{
    public static function fakeDisabledAndNoRealProvider(): self
    {
        return new self(
            'No summary provider is bound: the fake Gemini provider is disabled (sift.fakes.gemini) '
            .'and no real provider exists in this release. Set SIFT_FAKE_GEMINI=true or bind a real SummaryProvider.'
        );
    }
}
