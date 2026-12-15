<?php

namespace App\Modules\Sources\Application\Contracts;

interface SourceHttpClientFactory
{
    /**
     * Create a client bound to one source. The source's effective policy is
     * read again on every request.
     *
     * @param  array<string, scalar|null>  $logContext  Run, correlation or job identifiers added to every log line.
     */
    public function forSource(string $sourceCode, array $logContext = [], ?int $maxResponseBytes = null): SourceHttpClient;
}
