<?php

namespace App\Modules\Sources\Application\Data;

use InvalidArgumentException;

/**
 * Stable pointer to one listing on a source, produced by discovery.
 */
final readonly class ListingReference
{
    public function __construct(
        public string $sourceCode,
        public string $externalId,
        public string $url,
    ) {
        if ($sourceCode === '' || $externalId === '' || $url === '') {
            throw new InvalidArgumentException('A listing reference needs a source code, an external id and a URL.');
        }
    }
}
