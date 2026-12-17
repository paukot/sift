<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * Builds `ListingCandidate::$technologyRequirements` from a board's structured
 * skill sections: a label in the required section is `required`, one only in
 * the nice-to-have section is `optional`, and a label in both counts as
 * required. Labels in neither section stay out of the map (`mentioned`).
 */
final class SkillRequirements
{
    /**
     * @param  list<string>  $technologies  The candidate's technology labels.
     * @param  list<string>  $required
     * @param  list<string>  $optional
     * @return array<string, string>
     */
    public static function forLabels(array $technologies, array $required, array $optional): array
    {
        $requirements = [];

        foreach ($technologies as $label) {
            if (in_array($label, $required, true)) {
                $requirements[$label] = 'required';
            } elseif (in_array($label, $optional, true)) {
                $requirements[$label] = 'optional';
            }
        }

        return $requirements;
    }
}
