<?php

namespace App\Modules\Summaries\Domain;

use LogicException;

/**
 * Raised when the application asks for a summary provider while the fake one
 * is disabled and no Gemini API key and model are configured.
 */
final class SummaryProviderNotConfigured extends LogicException
{
    public static function fakeDisabledAndNoRealProvider(): self
    {
        return new self(
            'No summary provider is bound: the fake Gemini provider is disabled (sift.fakes.gemini) '
            .'and Gemini is not configured. Set SIFT_FAKE_GEMINI=true, or set SIFT_GEMINI_API_KEY and SIFT_GEMINI_MODEL.'
        );
    }
}
