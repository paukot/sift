<?php

namespace App\Modules\Taxonomy\Domain;

use InvalidArgumentException;

/**
 * Builds a Dictionary from the in-code definition array (see
 * Resources/dictionaries/core-1.php for the shape) and rejects a malformed
 * definition: unknown types, modes or contexts, empty normalized aliases,
 * duplicate term codes, aliases or parents that point nowhere.
 *
 * Collisions between aliases are NOT thrown here; Dictionary::collisions()
 * reports them so the integrity test and the sync service can decide.
 */
final class DictionaryFactory
{
    private const DEFAULT_PHRASE_CONFIDENCE = 95;

    private const DEFAULT_TOKEN_CONFIDENCE = 80;

    public function __construct(private readonly TextNormalizer $textNormalizer = new TextNormalizer) {}

    /**
     * @param  array<string, mixed>  $definition
     */
    public function fromDefinition(array $definition): Dictionary
    {
        $bundle = $this->string($definition['bundle'] ?? null, 'bundle');
        $version = $this->string($definition['version'] ?? null, 'version');
        $typeDefinitions = $this->array($definition['terms'] ?? null, 'terms');

        $terms = [];
        $aliases = [];
        $seenTerms = [];

        foreach ($typeDefinitions as $typeName => $termDefinitions) {
            $type = TaxonomyType::tryFrom((string) $typeName)
                ?? throw new InvalidArgumentException('Unknown taxonomy type "'.$typeName.'".');

            foreach ($this->array($termDefinitions, (string) $typeName) as $code => $termDefinition) {
                $code = (string) $code;
                $path = $type->value.'.'.$code;
                $termDefinition = $this->array($termDefinition, $path);

                $term = new DictionaryTerm(
                    type: $type,
                    code: $code,
                    displayName: $this->string($termDefinition['name'] ?? null, $path.'.name'),
                    parentCode: isset($termDefinition['parent']) ? $this->string($termDefinition['parent'], $path.'.parent') : null,
                    meta: $this->meta($termDefinition['meta'] ?? [], $path.'.meta'),
                );

                if (isset($seenTerms[$term->key()])) {
                    throw new InvalidArgumentException('Duplicate term '.$term->key().'.');
                }

                $seenTerms[$term->key()] = $term;
                $terms[] = $term;

                foreach ($this->aliasesOf($type, $code, $termDefinition['aliases'] ?? [], $path) as $alias) {
                    $aliases[] = $alias;
                }
            }
        }

        foreach ($terms as $term) {
            if ($term->parentCode !== null && ! isset($seenTerms[$term->type->value.'|'.$term->parentCode])) {
                throw new InvalidArgumentException('Term '.$term->key().' has an unknown parent "'.$term->parentCode.'".');
            }
        }

        return new Dictionary($bundle, $version, $terms, $aliases);
    }

    /**
     * @return list<DictionaryAlias>
     */
    private function aliasesOf(TaxonomyType $type, string $code, mixed $definition, string $path): array
    {
        $aliases = [];

        foreach ($this->array($definition, $path.'.aliases') as $languageName => $entries) {
            $language = AliasLanguage::tryFrom((string) $languageName)
                ?? throw new InvalidArgumentException('Unknown alias language "'.$languageName.'" at '.$path.'.');

            foreach ($this->array($entries, $path.'.aliases.'.$languageName) as $entry) {
                $aliases[] = $this->alias($type, $code, $language, $entry, $path);
            }
        }

        return $aliases;
    }

    private function alias(TaxonomyType $type, string $code, AliasLanguage $language, mixed $entry, string $path): DictionaryAlias
    {
        $options = is_array($entry) ? $entry : [$entry];
        $text = $this->string($options[0] ?? null, $path.'.aliases');
        $normalized = $this->textNormalizer->forMatching($text);

        if ($normalized === '') {
            throw new InvalidArgumentException('Alias "'.$text.'" of '.$path.' normalizes to an empty string.');
        }

        $mode = MatchMode::tryFrom($this->string($options['mode'] ?? MatchMode::ExactPhrase->value, $path.'.mode'))
            ?? throw new InvalidArgumentException('Unknown match mode for alias "'.$text.'" of '.$path.'.');

        $context = null;

        if (isset($options['context'])) {
            $context = MatchContext::tryFrom($this->string($options['context'], $path.'.context'))
                ?? throw new InvalidArgumentException('Unknown context for alias "'.$text.'" of '.$path.'.');
        }

        $confidence = $options['confidence'] ?? ($mode === MatchMode::Token ? self::DEFAULT_TOKEN_CONFIDENCE : self::DEFAULT_PHRASE_CONFIDENCE);

        if (! is_int($confidence) || $confidence < 1 || $confidence > 100) {
            throw new InvalidArgumentException('Confidence of alias "'.$text.'" of '.$path.' must be an integer from 1 to 100.');
        }

        return new DictionaryAlias(
            type: $type,
            termCode: $code,
            alias: $text,
            normalizedAlias: $normalized,
            tokens: explode(' ', $normalized),
            language: $language,
            mode: $mode,
            context: $context,
            scope: isset($options['scope']) ? $this->string($options['scope'], $path.'.scope') : null,
            confidence: $confidence,
        );
    }

    /**
     * @return array<string, string|int>
     */
    private function meta(mixed $meta, string $path): array
    {
        $values = [];

        foreach ($this->array($meta, $path) as $key => $value) {
            if (! is_string($value) && ! is_int($value)) {
                throw new InvalidArgumentException('Meta value '.$path.'.'.$key.' must be a string or an integer.');
            }

            $values[(string) $key] = $value;
        }

        ksort($values);

        return $values;
    }

    private function string(mixed $value, string $path): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('Dictionary definition: "'.$path.'" must be a non-empty string.');
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function array(mixed $value, string $path): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Dictionary definition: "'.$path.'" must be an array.');
        }

        return $value;
    }
}
