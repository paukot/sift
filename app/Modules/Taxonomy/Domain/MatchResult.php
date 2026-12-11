<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * The outcome of looking a label up in a dictionary: the aliases that matched,
 * ordered by position in the label, and the alias texts that were found but
 * deliberately not applied because they are only valid in another context.
 */
final readonly class MatchResult
{
    /**
     * @param  list<AliasMatch>  $matches
     * @param  list<string>  $skippedAliases  normalized alias texts, each listed once
     */
    public function __construct(
        public array $matches,
        public array $skippedAliases = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->matches === [];
    }

    /**
     * @return list<string>
     */
    public function termCodes(): array
    {
        return array_values(array_unique(array_map(fn (AliasMatch $match): string => $match->termCode(), $this->matches)));
    }
}
