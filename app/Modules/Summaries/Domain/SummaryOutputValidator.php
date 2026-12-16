<?php

namespace App\Modules\Summaries\Domain;

use JsonException;
use stdClass;

/**
 * Strict validation of provider output (docs/07, sections 2 and 3, steps 7
 * and 8). It interprets the subset of JSON Schema that the summary schema
 * uses, then checks that every factual claim cites an input line that really
 * was sent. Anything that fails is rejected whole: there is no partial or
 * repaired summary.
 */
final class SummaryOutputValidator
{
    private const FACT_LISTS = [
        'responsibilities', 'mustHaveSkills', 'niceToHaveSkills', 'teamContext',
        'languageRequirements', 'compensationFacts', 'recruitmentProcess', 'benefits',
    ];

    /** Single-value fields, by the key that holds the value. */
    private const SINGLE_FACTS = ['domain' => 'value', 'workArrangement' => 'text'];

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $evidenceIds  the ids of the input lines that were sent
     * @return array<string, mixed>
     *
     * @throws InvalidSummaryOutput
     */
    public function validate(string $rawOutput, array $schema, array $evidenceIds): array
    {
        try {
            $decoded = json_decode($rawOutput, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidSummaryOutput('The output is not valid JSON.');
        }

        $this->check($decoded, $schema, '$');

        /** @var array<string, mixed> $output */
        $output = json_decode($rawOutput, true, 32, JSON_THROW_ON_ERROR);
        $this->checkEvidence($output, array_fill_keys($evidenceIds, true));

        return $output;
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function check(mixed $value, array $schema, string $path): void
    {
        $types = (array) ($schema['type'] ?? []);
        $actual = match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => 'array',
            $value instanceof stdClass => 'object',
            default => 'unknown',
        };

        if (! in_array($actual, $types, true)) {
            throw new InvalidSummaryOutput("{$path} has the wrong type.");
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            throw new InvalidSummaryOutput("{$path} is not one of the allowed values.");
        }

        if (is_string($value) && isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
            throw new InvalidSummaryOutput("{$path} is too long.");
        }

        if (is_array($value)) {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                throw new InvalidSummaryOutput("{$path} has too many items.");
            }

            $items = is_array($schema['items'] ?? null) ? $schema['items'] : [];

            foreach ($value as $index => $item) {
                $this->check($item, $items, "{$path}[{$index}]");
            }
        }

        if ($value instanceof stdClass) {
            $this->checkObject((array) $value, $schema, $path);
        }
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  array<array-key, mixed>  $schema
     */
    private function checkObject(array $value, array $schema, string $path): void
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

        foreach ((array) ($schema['required'] ?? []) as $name) {
            if (! array_key_exists((string) $name, $value)) {
                throw new InvalidSummaryOutput("{$path}.{$name} is missing.");
            }
        }

        foreach ($value as $name => $item) {
            if (! isset($properties[$name]) || ! is_array($properties[$name])) {
                // The unknown key is model output, so it is not repeated here.
                throw new InvalidSummaryOutput("{$path} has a property the schema does not allow.");
            }

            $this->check($item, $properties[$name], "{$path}.{$name}");
        }
    }

    /**
     * @param  array<string, mixed>  $output  already valid against the schema
     * @param  array<string, true>  $known
     */
    private function checkEvidence(array $output, array $known): void
    {
        if (trim((string) $output['summary']) === '') {
            throw new InvalidSummaryOutput('$.summary is empty.');
        }

        foreach (self::FACT_LISTS as $list) {
            /** @var list<array{evidence: list<string>}> $items */
            $items = $output[$list];

            foreach ($items as $index => $item) {
                $this->requireKnownEvidence($item['evidence'], $known, "\$.{$list}[{$index}]");
            }
        }

        foreach (self::SINGLE_FACTS as $field => $valueKey) {
            /** @var array<string, mixed> $fact */
            $fact = $output[$field];
            /** @var list<string> $evidence */
            $evidence = $fact['evidence'];

            if ($fact[$valueKey] !== null) {
                $this->requireKnownEvidence($evidence, $known, "\$.{$field}");
            } elseif ($evidence !== []) {
                throw new InvalidSummaryOutput("\$.{$field} cites evidence for no value.");
            }
        }
    }

    /**
     * @param  list<string>  $evidence
     * @param  array<string, true>  $known
     */
    private function requireKnownEvidence(array $evidence, array $known, string $path): void
    {
        if ($evidence === []) {
            throw new InvalidSummaryOutput("{$path} has no evidence.");
        }

        foreach ($evidence as $id) {
            if (! isset($known[$id])) {
                throw new InvalidSummaryOutput("{$path} cites an input line that was not sent.");
            }
        }
    }
}
