<?php

namespace App\Modules\Sources\Infrastructure;

use Illuminate\Contracts\Config\Repository;

/**
 * Reads an adapter's configured scope list (categories, list slugs, keywords).
 * A configured list is trimmed, optionally lowercased and stripped of blanks
 * and non-strings; an empty configured list stays empty. Only a missing or
 * non-list value falls back to the defaults.
 */
final class ScopeConfig
{
    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function terms(Repository $config, string $key, array $default, bool $lowercase = true): array
    {
        $configured = $config->get($key, $default);

        if (! is_array($configured)) {
            return $default;
        }

        $terms = [];

        foreach ($configured as $item) {
            $term = is_string($item) ? trim($item) : '';
            $term = $lowercase ? strtolower($term) : $term;

            if ($term !== '') {
                $terms[] = $term;
            }
        }

        return $terms;
    }
}
