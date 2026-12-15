<?php

namespace App\Modules\Matching\Domain;

/**
 * The partial result of one rule group: the fraction of a component it earns, in
 * permille, and the reasons it produced.
 */
final readonly class Assessment
{
    /**
     * @param  list<Reason>  $reasons
     */
    public function __construct(
        public int $permille,
        public array $reasons = [],
    ) {}
}
