<?php

namespace App\Modules\Taxonomy\Infrastructure\Persistence;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\DictionaryFactory;
use LogicException;

/**
 * Builds the dictionary from its in-code definition, once per instance (the
 * service provider registers it as a singleton, so once per process). The
 * normalizer therefore never queries the database per label.
 *
 * When a dictionary version is bumped, DEFINITION_FILE changes with it.
 */
final class CodeDictionarySource implements DictionarySource
{
    public const DEFINITION_FILE = 'core-4.php';

    private ?Dictionary $dictionary = null;

    public function __construct(private readonly DictionaryFactory $factory = new DictionaryFactory) {}

    public function current(): Dictionary
    {
        return $this->dictionary ??= $this->load();
    }

    private function load(): Dictionary
    {
        $path = dirname(__DIR__, 2).'/Resources/dictionaries/'.self::DEFINITION_FILE;
        $definition = require $path;

        if (! is_array($definition)) {
            throw new LogicException('The taxonomy dictionary file '.self::DEFINITION_FILE.' must return an array.');
        }

        /** @var array<string, mixed> $definition */
        $dictionary = $this->factory->fromDefinition($definition);
        $collisions = $dictionary->collisions();

        if ($collisions !== []) {
            throw new LogicException('Dictionary "'.$dictionary->version.'" has colliding aliases: '.implode('; ', $collisions));
        }

        return $dictionary;
    }
}
