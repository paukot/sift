<?php

namespace Tests\Support;

use App\Shared\Http\HostResolver;

/**
 * Host resolver that answers from a map, so no test performs a DNS lookup.
 * Unknown hosts resolve to a documentation-range public-looking address.
 */
final class FakeHostResolver implements HostResolver
{
    public const PUBLIC_ADDRESS = '93.184.216.34';

    /**
     * @param  array<string, list<string>>  $hosts
     */
    public function __construct(private array $hosts = []) {}

    /**
     * @param  list<string>  $addresses
     */
    public function map(string $host, array $addresses): void
    {
        $this->hosts[$host] = $addresses;
    }

    /**
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        return $this->hosts[$host] ?? [self::PUBLIC_ADDRESS];
    }
}
