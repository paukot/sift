<?php

namespace App\Modules\Sources\Application\Data;

use InvalidArgumentException;

/**
 * Stable pointer to one listing on a source, produced by discovery.
 *
 * `hints` carry what discovery already knows and are the only way a source
 * whose list pages hold every field (an inline source) hands its data to
 * fetch(): fetch() then reads the hints and sends no request. For a source
 * that needs a detail page the hints are small facts such as `lastmod` or a
 * category slug. Hints are JSON-safe (scalars, null and nested arrays of
 * them), never a page body and never personal data.
 *
 * `inScope` is false when the reference belongs to something the admin does
 * not track (a category the adapter is configured to skip). Ingestion creates
 * nothing for an out-of-scope reference; an already tracked one only gets a
 * discovery sighting.
 */
final readonly class ListingReference
{
    /**
     * @param  array<string, mixed>  $hints
     */
    public function __construct(
        public string $sourceCode,
        public string $externalId,
        public string $url,
        public array $hints = [],
        public bool $inScope = true,
    ) {
        if ($sourceCode === '' || $externalId === '' || $url === '') {
            throw new InvalidArgumentException('A listing reference needs a source code, an external id and a URL.');
        }

        if (! self::isJsonSafe($hints)) {
            throw new InvalidArgumentException('Reference hints must hold only scalars, null and arrays of them.');
        }
    }

    private static function isJsonSafe(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_float($value)) {
            return is_finite($value);
        }

        if (is_scalar($value)) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! self::isJsonSafe($item)) {
                return false;
            }
        }

        return true;
    }
}
