<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

/**
 * When a source may be polled and whether that is the case right now.
 */
final readonly class PollingWindowStatus
{
    public function __construct(
        /** For example "Mon-Fri 08:00-18:00 Europe/Warsaw". */
        public string $description,
        public bool $open,
        /** UTC instant at which the window opens next; null while it is open. */
        public ?DateTimeImmutable $nextOpeningAt,
    ) {}
}
