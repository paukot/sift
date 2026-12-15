<?php

namespace App\Modules\Matching\Domain;

/**
 * The technology terms of a preset as canonical taxonomy codes, never raw
 * substrings (docs/06, section 3). `excludedRequiredSkills` disqualifies a
 * listing only when it REQUIRES the term, so "WordPress is a plus" does not.
 */
final readonly class PresetSkills
{
    /**
     * @param  list<string>  $requiredAny  at least one must be covered when the list is not empty
     * @param  list<string>  $requiredAll  every one must be covered
     * @param  list<string>  $preferred
     * @param  list<string>  $neutral  accepted, neither scored nor penalised
     * @param  list<string>  $excludedRequiredSkills
     */
    public function __construct(
        public array $requiredAny,
        public array $requiredAll,
        public array $preferred,
        public array $neutral,
        public array $excludedRequiredSkills,
    ) {}

    /**
     * Every code of every group, in canonical order and without repeats.
     *
     * @return list<string>
     */
    public function allCodes(): array
    {
        $codes = array_merge($this->requiredAny, $this->requiredAll, $this->preferred, $this->neutral, $this->excludedRequiredSkills);
        sort($codes, SORT_STRING);

        return array_values(array_unique($codes));
    }

    /**
     * @return array{requiredAny: list<string>, requiredAll: list<string>, preferred: list<string>, neutral: list<string>, excludedRequiredSkills: list<string>}
     */
    public function toArray(): array
    {
        return [
            'requiredAny' => $this->requiredAny,
            'requiredAll' => $this->requiredAll,
            'preferred' => $this->preferred,
            'neutral' => $this->neutral,
            'excludedRequiredSkills' => $this->excludedRequiredSkills,
        ];
    }
}
