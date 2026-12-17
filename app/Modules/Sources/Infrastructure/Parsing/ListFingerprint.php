<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * The digest an adapter puts into a reference's `list_fingerprint` hint: the
 * adapter version plus the list-page fields that describe the offer. A detail
 * fetch stores it with the listing; discovery that later sees a different
 * digest (the list data changed, or a newer adapter reads the page) plans the
 * detail page again. Fields that move with every poll (page number, search
 * keyword, "new" badges, sitemap lastmod) must stay out.
 */
final class ListFingerprint
{
    /**
     * @param  array<string, mixed>  $stableFields
     */
    public static function of(string $adapterVersion, array $stableFields): string
    {
        ksort($stableFields);

        return hash('sha256', $adapterVersion."\n".json_encode($stableFields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
