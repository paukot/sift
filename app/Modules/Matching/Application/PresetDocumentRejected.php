<?php

namespace App\Modules\Matching\Application;

use RuntimeException;

/**
 * A preset configuration typed by a person was refused. It carries every
 * violation at once, keyed by the dotted path of the field, so a form can show
 * them all together.
 */
final class PresetDocumentRejected extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $violations  messages by dotted field path
     */
    public function __construct(public readonly array $violations, string $message)
    {
        parent::__construct($message);
    }
}
