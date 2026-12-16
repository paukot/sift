<?php

namespace App\Modules\Notifications\Domain;

/**
 * Strips bot tokens, bearer headers, and webhook secrets from diagnostics and errors (docs/07, section 11).
 */
final class SecretRedactor
{
    /**
     * @param  list<string>  $explicitSecrets
     */
    public static function redact(string $input, array $explicitSecrets = []): string
    {
        $sanitized = $input;

        foreach ($explicitSecrets as $secret) {
            if ($secret !== '') {
                $sanitized = str_replace($secret, '[REDACTED]', $sanitized);
            }
        }

        $patterns = [
            '/https?:\/\/(?:[a-z0-9-]+\.)?discord(?:app)?\.com\/api\/webhooks\/[0-9]+\/[A-Za-z0-9_.\-]+/i' => 'https://discord.com/api/webhooks/[REDACTED]/[REDACTED]',
            '/\b(Bot|Bearer)\s+[A-Za-z0-9_.\-]{8,}/i' => '$1 [REDACTED]',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $replaced = preg_replace($pattern, $replacement, $sanitized);
            if ($replaced !== null) {
                $sanitized = $replaced;
            }
        }

        return $sanitized;
    }

    /**
     * Recursively redact strings inside a structured metadata array.
     *
     * @param  array<mixed>  $data
     * @param  list<string>  $explicitSecrets
     * @return array<mixed>
     */
    public static function redactArray(array $data, array $explicitSecrets = []): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $clean[$key] = self::redact($value, $explicitSecrets);

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::redactArray($value, $explicitSecrets);

                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }
}
