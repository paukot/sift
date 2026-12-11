<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Application\Data\SourceResponse;
use App\Modules\Sources\Domain\Failure\SourceFailure;

/**
 * The only HTTP capability an adapter receives. Every request is checked
 * against the source's effective policy before any network I/O.
 */
interface SourceHttpClient
{
    /**
     * @throws SourceFailure Classified failure; PolicyBlocked is thrown before any request is sent.
     */
    public function send(string $method, string $url): SourceResponse;

    /**
     * @throws SourceFailure
     */
    public function get(string $url): SourceResponse;
}
