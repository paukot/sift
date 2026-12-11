<?php

namespace App\Modules\Sources\Domain;

use InvalidArgumentException;

/**
 * One allowlist entry: a glob pattern that is valid only on one host.
 */
final readonly class AllowedPath
{
    public string $host;

    public function __construct(string $host, public string $path)
    {
        $this->host = strtolower($host);

        if ($this->host === '' || ! str_starts_with($path, '/')) {
            throw new InvalidArgumentException('An allowed path needs a host and a pattern starting with a slash.');
        }
    }

    /**
     * @return array{host: string, path: string}
     */
    public function toArray(): array
    {
        return ['host' => $this->host, 'path' => $this->path];
    }
}
