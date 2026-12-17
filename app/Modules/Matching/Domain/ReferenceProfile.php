<?php

namespace App\Modules\Matching\Domain;

/**
 * What a discovery reference says about an offer before its page is read: the
 * title text (or the slug's words), the technology terms recognised in it and
 * in the board's labels, and the seniority codes. Built by the application
 * layer from the board's signals; read by ReferenceRelevance.
 */
final readonly class ReferenceProfile
{
    /**
     * @param  list<InputTerm>  $terms
     * @param  list<string>  $seniorityCodes
     */
    public function __construct(
        public string $text,
        public array $terms = [],
        public array $seniorityCodes = [],
    ) {}
}
