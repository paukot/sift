<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Data\SourceResponse;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\SourceFailure;

/**
 * Decorator that counts the requests that passed the policy gate. A failure
 * other than PolicyBlocked means a request was attempted, so it counts too.
 */
final readonly class CountingSourceHttpClient implements SourceHttpClient
{
    public function __construct(
        private SourceHttpClient $inner,
        private RequestCounter $counter,
    ) {}

    public function send(string $method, string $url): SourceResponse
    {
        try {
            $response = $this->inner->send($method, $url);
        } catch (PolicyBlocked $blocked) {
            throw $blocked;
        } catch (SourceFailure $failure) {
            $this->counter->increment();

            throw $failure;
        }

        $this->counter->addBytes(strlen($response->body));
        $this->counter->increment();

        return $response;
    }

    public function get(string $url): SourceResponse
    {
        return $this->send('GET', $url);
    }
}
