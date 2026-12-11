<?php

namespace App\Shared\Http;

/**
 * A URL that passed UrlGuard: http(s), no credentials, only public addresses.
 */
final readonly class SafeUrl
{
    /**
     * @param  list<string>  $resolvedAddresses
     */
    public function __construct(
        public string $url,
        public string $scheme,
        public string $host,
        public ?int $port,
        public string $path,
        public ?string $query,
        public array $resolvedAddresses,
    ) {}

    /**
     * Resolve a redirect Location header against this URL. The result is not
     * trusted: it must go through UrlGuard and the policy again.
     */
    public function resolveReference(string $location): string
    {
        $location = trim($location);

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return $location;
        }

        $authority = $this->host.($this->port !== null ? ':'.$this->port : '');

        if (str_starts_with($location, '//')) {
            return $this->scheme.':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $this->scheme.'://'.$authority.$location;
        }

        $directory = substr($this->path, 0, (int) strrpos($this->path, '/') + 1);

        return $this->scheme.'://'.$authority.$directory.$location;
    }
}
