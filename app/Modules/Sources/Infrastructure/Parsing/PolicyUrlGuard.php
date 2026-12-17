<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

use App\Modules\Sources\Domain\RequestTarget;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Checks a discovered URL against the effective policy before an adapter
 * queues or follows it: the host must be allowed, the path must not be
 * forbidden and must match an allowed path. The HTTP client enforces the
 * same rules again when the request is made; this check keeps forbidden URLs
 * out of cursors and fetch tasks in the first place.
 */
final class PolicyUrlGuard
{
    public static function permits(string $url, SourcePolicy $policy): bool
    {
        $target = RequestTarget::fromUrl($url);

        if ($target === null) {
            return false;
        }

        $terms = $policy->terms;

        return $terms->allowsHost($target->host)
            && ! $terms->forbidsPath($target)
            && $terms->allowsPath($target);
    }
}
