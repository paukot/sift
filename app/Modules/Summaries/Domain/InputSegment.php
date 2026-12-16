<?php

namespace App\Modules\Summaries\Domain;

use InvalidArgumentException;

/**
 * One labeled line of provider input. The id is what a claim in the output
 * cites as evidence, for example `paragraph:4` or `skills.required:2`.
 */
final readonly class InputSegment
{
    public function __construct(public string $id, public string $text)
    {
        if (preg_match('/^[a-z_.]+:[1-9][0-9]*$/', $id) !== 1 || trim($text) === '') {
            throw new InvalidArgumentException('An input segment needs a labeled id and text.');
        }
    }

    public function line(): string
    {
        return "[{$this->id}] {$this->text}";
    }
}
