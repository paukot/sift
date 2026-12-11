<?php

namespace App\Shared\Http;

/**
 * Resolves a host name to its IP addresses so UrlGuard can reject internal
 * destinations. Tests bind a fake so no DNS lookup happens.
 */
interface HostResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $host): array;
}
