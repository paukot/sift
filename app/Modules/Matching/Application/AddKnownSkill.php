<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * A preset's document with one more skill the user knows, for the edit form to
 * start from. It goes under neutral: there it counts as known where a listing
 * requires it, and costs a listing that does not name it nothing.
 */
final readonly class AddKnownSkill
{
    public function __construct(private TaxonomyTermLookup $terms) {}

    /**
     * @return array{name: string, document: array<string, mixed>}|null null when the code is no technology or the preset names it already
     */
    public function __invoke(PresetConfiguration $configuration, string $code): ?array
    {
        $document = $configuration->toCanonicalArray();
        $skills = $configuration->skills->toArray();

        if (in_array($code, array_merge(...array_values($skills)), true)) {
            return null;
        }

        foreach ($this->terms->termsOfType(TaxonomyType::Technology) as $term) {
            if ($term->code === $code) {
                $skills['neutral'][] = $code;

                return ['name' => $term->displayName, 'document' => [...$document, 'skills' => $skills]];
            }
        }

        return null;
    }
}
