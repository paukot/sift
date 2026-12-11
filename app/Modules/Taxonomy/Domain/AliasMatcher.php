<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * Finds the aliases of one taxonomy type in a label.
 *
 * Phrase aliases are matched on token boundaries, leftmost and longest first,
 * and a matched token is consumed so "java script" never also yields "java".
 * Token aliases match when all their tokens occur anywhere in the label. An
 * alias with a context (or a source scope) that does not fit the label is not
 * applied; when only the context is wrong, its text is reported as skipped so
 * the caller can warn instead of guessing ("ts" in a title).
 *
 * Pure and deterministic: the same dictionary and input give the same result.
 */
final class AliasMatcher
{
    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly TextNormalizer $textNormalizer = new TextNormalizer,
    ) {}

    public function match(TaxonomyType $type, string $text, MatchContext $context, ?string $sourceCode = null): MatchResult
    {
        $tokens = $this->textNormalizer->tokens($text);
        $tokenCount = count($tokens);
        $maxLength = $this->dictionary->maxPhraseTokens($type);

        $matches = [];
        $skipped = [];
        $position = 0;

        while ($position < $tokenCount) {
            $matched = false;
            $pendingSkipped = [];

            for ($length = min($maxLength, $tokenCount - $position); $length >= 1; $length--) {
                $phrase = implode(' ', array_slice($tokens, $position, $length));
                $candidates = $this->dictionary->phraseAliases($type, $phrase);

                if ($candidates === []) {
                    continue;
                }

                $eligible = array_values(array_filter(
                    $candidates,
                    fn (DictionaryAlias $alias): bool => $alias->appliesTo($context, $sourceCode),
                ));

                if ($eligible === []) {
                    foreach ($candidates as $candidate) {
                        if ($candidate->appliesToScope($sourceCode) && ! $candidate->appliesToContext($context)) {
                            $pendingSkipped[] = $phrase;

                            break;
                        }
                    }

                    continue;
                }

                $matches[] = new AliasMatch($this->mostSpecific($eligible), $position, $length === $tokenCount);
                $position += $length;
                $matched = true;

                break;
            }

            if (! $matched) {
                array_push($skipped, ...$pendingSkipped);
                $position++;
            }
        }

        return new MatchResult(
            $this->addTokenMatches($type, $tokens, $context, $sourceCode, $matches),
            array_values(array_unique($skipped)),
        );
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<AliasMatch>  $matches
     * @return list<AliasMatch>
     */
    private function addTokenMatches(TaxonomyType $type, array $tokens, MatchContext $context, ?string $sourceCode, array $matches): array
    {
        $firstIndex = [];

        foreach ($tokens as $index => $token) {
            $firstIndex[$token] ??= $index;
        }

        $alreadyMatched = array_map(fn (AliasMatch $match): string => $match->termCode(), $matches);

        foreach ($this->dictionary->tokenAliases($type) as $alias) {
            if (! $alias->appliesTo($context, $sourceCode) || in_array($alias->termCode, $alreadyMatched, true)) {
                continue;
            }

            $first = PHP_INT_MAX;

            foreach ($alias->tokens as $aliasToken) {
                if (! isset($firstIndex[$aliasToken])) {
                    continue 2;
                }

                $first = min($first, $firstIndex[$aliasToken]);
            }

            $matches[] = new AliasMatch($alias, $first, count(array_unique($alias->tokens)) === count($firstIndex));
            $alreadyMatched[] = $alias->termCode;
        }

        usort($matches, fn (AliasMatch $left, AliasMatch $right): int => $left->position <=> $right->position);

        return $matches;
    }

    /**
     * @param  non-empty-list<DictionaryAlias>  $aliases
     */
    private function mostSpecific(array $aliases): DictionaryAlias
    {
        $best = $aliases[0];

        foreach ($aliases as $alias) {
            $rank = [$alias->confidence, $alias->scope !== null ? 1 : 0, $alias->context !== null ? 1 : 0];
            $bestRank = [$best->confidence, $best->scope !== null ? 1 : 0, $best->context !== null ? 1 : 0];

            if ($rank > $bestRank) {
                $best = $alias;
            }
        }

        return $best;
    }
}
