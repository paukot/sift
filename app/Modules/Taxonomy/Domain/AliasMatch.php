<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * An alias found in a label. `coversWholeLabel` is true when the alias is
 * everything the label says ("Regular"), false when it is part of a longer
 * text ("Regular level, 3 years").
 */
final readonly class AliasMatch
{
    public function __construct(
        public DictionaryAlias $alias,
        public int $position,
        public bool $coversWholeLabel,
    ) {}

    public function termCode(): string
    {
        return $this->alias->termCode;
    }
}
