<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * One way a canonical term is written in a listing.
 *
 * `normalizedAlias` is the TextNormalizer matching form. `context` limits the
 * alias to one kind of field, `scope` to one source code, and `confidence`
 * (0-100) is how much a match is trusted before the normalizer adjusts it.
 */
final readonly class DictionaryAlias
{
    /**
     * @param  list<string>  $tokens
     */
    public function __construct(
        public TaxonomyType $type,
        public string $termCode,
        public string $alias,
        public string $normalizedAlias,
        public array $tokens,
        public AliasLanguage $language,
        public MatchMode $mode,
        public ?MatchContext $context,
        public ?string $scope,
        public int $confidence,
    ) {}

    public function appliesTo(MatchContext $context, ?string $sourceCode): bool
    {
        return $this->appliesToContext($context) && $this->appliesToScope($sourceCode);
    }

    public function appliesToContext(MatchContext $context): bool
    {
        return $this->context === null || $this->context === $context;
    }

    public function appliesToScope(?string $sourceCode): bool
    {
        return $this->scope === null || $this->scope === $sourceCode;
    }
}
