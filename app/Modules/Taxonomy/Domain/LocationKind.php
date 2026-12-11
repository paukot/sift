<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * What a normalized location refers to. `Unknown` keeps the raw text of a
 * place the dictionary does not know; it is never guessed into a city.
 */
enum LocationKind: string
{
    case City = 'city';
    case Country = 'country';
    case Remote = 'remote';
    case Unknown = 'unknown';
}
