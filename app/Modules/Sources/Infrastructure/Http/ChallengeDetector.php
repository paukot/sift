<?php

namespace App\Modules\Sources\Infrastructure\Http;

/**
 * Recognises CAPTCHA and bot-challenge responses (docs/02, section 8).
 *
 * Interstitial markers (a challenge page replacing the content) count on any
 * status. Widget and wording markers count only on error statuses, because a
 * normal listing page may legitimately embed a captcha in an application form.
 */
final class ChallengeDetector
{
    private const SCAN_BYTES = 65536;

    private const INTERSTITIAL_MARKERS = [
        'cf-challenge',
        'challenge-platform',
        '/cdn-cgi/challenge',
        'captcha-delivery.com',
        '<title>just a moment',
        'attention required! | cloudflare',
    ];

    private const ERROR_PAGE_MARKERS = [
        'captcha',
        'verify you are human',
        'are you a robot',
        'arkoselabs',
    ];

    /**
     * @param  array<string, string>  $headers  Lowercase header names.
     */
    public function isChallenge(int $status, array $headers, string $body): bool
    {
        if (str_contains(strtolower($headers['cf-mitigated'] ?? ''), 'challenge')) {
            return true;
        }

        $head = strtolower(substr($body, 0, self::SCAN_BYTES));

        if ($this->containsAny($head, self::INTERSTITIAL_MARKERS)) {
            return true;
        }

        return $status >= 400 && $this->containsAny($head, self::ERROR_PAGE_MARKERS);
    }

    /**
     * @param  list<string>  $markers
     */
    private function containsAny(string $haystack, array $markers): bool
    {
        foreach ($markers as $marker) {
            if (str_contains($haystack, $marker)) {
                return true;
            }
        }

        return false;
    }
}
