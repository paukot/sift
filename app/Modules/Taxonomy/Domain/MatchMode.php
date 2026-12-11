<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * How an alias is looked for in a label.
 *
 * ExactPhrase: the alias tokens appear next to each other, in order, on token
 * boundaries ("php" matches "PHP 8" but never "phpunit").
 * Token: every alias token appears somewhere in the label, in any order
 * ("praca zdalna" matches "zdalna praca").
 */
enum MatchMode: string
{
    case ExactPhrase = 'exact_phrase';
    case Token = 'token';
}
