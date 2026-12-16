<?php

namespace App\Modules\Summaries\Domain;

use RuntimeException;

/**
 * The versioned release of the prompt and output schema (docs/07, sections 4
 * and 5). Changing either file means a new version number here, which changes
 * the cache identity so old output is never served as if it matched.
 */
final class SummaryContract
{
    public const PROMPT_VERSION = 'summary-prompt-1';

    public const SCHEMA_VERSION = 1;

    public static function prompt(): string
    {
        return self::read('prompts/summary-1.txt');
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $schema = json_decode(self::read('schemas/summary-1.json'), true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($schema)) {
            throw new RuntimeException('The summary schema is not a JSON object.');
        }

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    private static function read(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__).'/Resources/'.$relativePath);

        if ($contents === false) {
            throw new RuntimeException("The summary resource {$relativePath} cannot be read.");
        }

        return $contents;
    }
}
