<?php

namespace App\Modules\Sources\Domain;

use InvalidArgumentException;
use RuntimeException;

/**
 * The board answered 404 or 410 for one listing's detail page: the offer is
 * gone or moved. An adapter's fetch() throws this instead of returning a body,
 * so ingestion records an `unavailable` observation. It is not a source
 * failure: the source works, one page does not exist. Whether the listing is
 * later marked removed is decided only by the lifecycle of complete discovery
 * runs, never by this signal alone.
 */
final class ListingUnavailable extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly ?string $sourceCode = null,
    ) {
        if ($httpStatus !== 404 && $httpStatus !== 410) {
            throw new InvalidArgumentException('A listing is unavailable on HTTP 404 or 410 only.');
        }

        parent::__construct('The listing page answered HTTP '.$httpStatus.'.');
    }
}
