<?php

namespace App\Modules\Sources\Domain;

/**
 * A short, readable list of what differs between two policy versions, for the
 * owner to check before and after publishing a catalog update. It reports the
 * fields that decide what may be requested and how often; any other difference
 * is summed up in one line, so a change is never reported as no change.
 */
final class PolicyTermsDiff
{
    /**
     * @return list<string> Empty when the two are equal.
     */
    public static function between(?SourcePolicyTerms $current, SourcePolicyTerms $next): array
    {
        if ($current === null) {
            return [
                'first version: status '.$next->status->value.', polling window '.self::window($next->pollingWindow).', '
                .$next->requestsPerMinute.' requests per minute, '.count($next->allowedPaths).' allowed paths',
            ];
        }

        if ($current->equals($next)) {
            return [];
        }

        $changes = [];

        if ($current->status !== $next->status) {
            $changes[] = 'status '.$current->status->value.' -> '.$next->status->value;
        }

        if ($current->permissions->automatedAccess !== $next->permissions->automatedAccess) {
            $changes[] = 'automated access '.self::yesNo($current->permissions->automatedAccess).' -> '.self::yesNo($next->permissions->automatedAccess);
        }

        if ($current->acquisitionMethod !== $next->acquisitionMethod) {
            $changes[] = 'acquisition method '.$current->acquisitionMethod.' -> '.$next->acquisitionMethod;
        }

        if (self::window($current->pollingWindow) !== self::window($next->pollingWindow)) {
            $changes[] = 'polling window '.self::window($current->pollingWindow).' -> '.self::window($next->pollingWindow);
        }

        if ($current->requestsPerMinute !== $next->requestsPerMinute) {
            $changes[] = 'rate '.$current->requestsPerMinute.' -> '.$next->requestsPerMinute.' requests per minute';
        }

        if ($current->maxConcurrency !== $next->maxConcurrency) {
            $changes[] = 'concurrency '.$current->maxConcurrency.' -> '.$next->maxConcurrency;
        }

        array_push(
            $changes,
            ...self::listChanges('allowed host', $current->allowedHosts, $next->allowedHosts),
            ...self::listChanges('allowed path', self::paths($current), self::paths($next)),
            ...self::listChanges('forbidden path', $current->forbiddenPaths, $next->forbiddenPaths),
        );

        return $changes === [] ? ['other terms changed (permissions, retention, review dates, reviewer or notes)'] : $changes;
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<string>
     */
    private static function listChanges(string $label, array $before, array $after): array
    {
        $changes = [];

        foreach (array_values(array_diff($after, $before)) as $added) {
            $changes[] = $label.' added: '.$added;
        }

        foreach (array_values(array_diff($before, $after)) as $removed) {
            $changes[] = $label.' removed: '.$removed;
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private static function paths(SourcePolicyTerms $terms): array
    {
        return array_map(static fn (AllowedPath $path): string => $path->host.' '.$path->path, $terms->allowedPaths);
    }

    private static function window(?PollingWindow $window): string
    {
        return $window?->describe() ?? 'none';
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'yes' : 'no';
    }
}
