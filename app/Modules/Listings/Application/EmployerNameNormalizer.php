<?php

namespace App\Modules\Listings\Application;

use App\Modules\Taxonomy\Domain\TextNormalizer;

/**
 * The identity form of an employer name: the taxonomy matching form (Unicode
 * compatibility folding, lowercase, Polish diacritics to ASCII, punctuation to
 * spaces). Two spellings that differ only in case, spacing, punctuation or
 * diacritics resolve to the same employer. Legal-form suffixes are NOT
 * stripped, so "X Sp. z o.o." and "X" stay two employers; EmployerLegalForm
 * links them where that matters (ADR-0013). A change here changes employer
 * identity, so treat it like a hash version bump.
 */
final readonly class EmployerNameNormalizer
{
    public function __construct(private TextNormalizer $text) {}

    /**
     * An empty string means the name carries no identity (blank or only
     * punctuation) and the listing has no employer.
     */
    public function normalize(string $name): string
    {
        return $this->text->forMatching($name);
    }
}
