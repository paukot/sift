<?php

namespace App\Modules\Taxonomy\Application\Contracts;

use App\Modules\Taxonomy\Domain\Dictionary;

/**
 * Where the current dictionary comes from. The implementation builds it once
 * per process, so normalizing a label never touches the database.
 */
interface DictionarySource
{
    public function current(): Dictionary;
}
