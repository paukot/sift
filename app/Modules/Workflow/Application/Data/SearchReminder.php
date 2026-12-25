<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * One vacancy or hand-entered application the user is reminded of.
 */
final readonly class SearchReminder
{
    /**
     * @param  'sift'|'manual'  $kind
     * @param  string  $id  the cluster id of a Sift vacancy, the entry id of a manual one
     * @param  string  $on  the Y-m-d day it is about: due, closing or taken down
     */
    public function __construct(
        public string $kind,
        public string $id,
        public string $title,
        public ?string $company,
        public string $on,
    ) {}
}
