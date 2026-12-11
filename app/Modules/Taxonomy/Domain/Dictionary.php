<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * An immutable, versioned set of canonical terms and the aliases that map
 * listing text to them (docs/05, section 6). `version` is the human label,
 * for example "core-1". The in-code definition is the single source of truth;
 * the taxonomy tables materialise it.
 *
 * The content hash covers the bundle, the version label, every term and every
 * alias, independent of the order they were written in, so any edit changes it.
 */
final class Dictionary
{
    /**
     * @var array<string, DictionaryTerm>
     */
    private array $termsByKey = [];

    /**
     * @var array<string, array<string, list<DictionaryAlias>>>
     */
    private array $phraseIndex = [];

    /**
     * @var array<string, int>
     */
    private array $maxPhraseTokens = [];

    /**
     * @var array<string, list<DictionaryAlias>>
     */
    private array $tokenAliases = [];

    /**
     * @param  list<DictionaryTerm>  $terms
     * @param  list<DictionaryAlias>  $aliases
     */
    public function __construct(
        public readonly string $bundle,
        public readonly string $version,
        private readonly array $terms,
        private readonly array $aliases,
    ) {
        foreach ($terms as $term) {
            $this->termsByKey[$term->key()] = $term;
        }

        foreach ($aliases as $alias) {
            $type = $alias->type->value;

            if ($alias->mode === MatchMode::Token) {
                $this->tokenAliases[$type][] = $alias;

                continue;
            }

            $this->phraseIndex[$type][$alias->normalizedAlias][] = $alias;
            $this->maxPhraseTokens[$type] = max($this->maxPhraseTokens[$type] ?? 1, count($alias->tokens));
        }
    }

    /**
     * @return list<DictionaryTerm>
     */
    public function terms(): array
    {
        return $this->terms;
    }

    /**
     * @return list<DictionaryAlias>
     */
    public function aliases(): array
    {
        return $this->aliases;
    }

    public function term(TaxonomyType $type, string $code): ?DictionaryTerm
    {
        return $this->termsByKey[$type->value.'|'.$code] ?? null;
    }

    /**
     * @return list<DictionaryAlias>
     */
    public function phraseAliases(TaxonomyType $type, string $normalizedPhrase): array
    {
        return $this->phraseIndex[$type->value][$normalizedPhrase] ?? [];
    }

    public function maxPhraseTokens(TaxonomyType $type): int
    {
        return $this->maxPhraseTokens[$type->value] ?? 1;
    }

    /**
     * @return list<DictionaryAlias>
     */
    public function tokenAliases(TaxonomyType $type): array
    {
        return $this->tokenAliases[$type->value] ?? [];
    }

    public function contentHash(): string
    {
        $terms = array_map(fn (DictionaryTerm $term): array => [
            $term->type->value, $term->code, $term->displayName, $term->parentCode, $term->meta,
        ], $this->terms);
        usort($terms, fn (array $left, array $right): int => [$left[0], $left[1]] <=> [$right[0], $right[1]]);

        $aliases = array_map(fn (DictionaryAlias $alias): array => [
            $alias->type->value, $alias->termCode, $alias->alias, $alias->normalizedAlias,
            $alias->language->value, $alias->mode->value, $alias->context?->value, $alias->scope, $alias->confidence,
        ], $this->aliases);
        usort($aliases, fn (array $left, array $right): int => $left <=> $right);

        return hash('sha256', json_encode([$this->bundle, $this->version, $terms, $aliases], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Describes every pair of aliases that would make the dictionary ambiguous:
     * the same normalized text of the same type pointing at two different terms
     * where both can apply to the same field and source, and exact duplicates.
     * An empty list means the dictionary is consistent.
     *
     * @return list<string>
     */
    public function collisions(): array
    {
        /** @var array<string, list<DictionaryAlias>> $groups */
        $groups = [];

        foreach ($this->aliases as $alias) {
            $groups[$alias->type->value.'|'.$alias->normalizedAlias][] = $alias;
        }

        $collisions = [];

        foreach ($groups as $key => $group) {
            $count = count($group);

            for ($first = 0; $first < $count; $first++) {
                for ($second = $first + 1; $second < $count; $second++) {
                    $left = $group[$first];
                    $right = $group[$second];

                    if (! $this->canApplyTogether($left, $right)) {
                        continue;
                    }

                    $collisions[] = $left->termCode === $right->termCode
                        ? sprintf('duplicate alias "%s" for %s', $key, $left->termCode)
                        : sprintf('alias "%s" maps to both %s and %s', $key, $left->termCode, $right->termCode);
                }
            }
        }

        return $collisions;
    }

    private function canApplyTogether(DictionaryAlias $left, DictionaryAlias $right): bool
    {
        $contextsOverlap = $left->context === null || $right->context === null || $left->context === $right->context;
        $scopesOverlap = $left->scope === null || $right->scope === null || $left->scope === $right->scope;

        return $contextsOverlap && $scopesOverlap;
    }
}
