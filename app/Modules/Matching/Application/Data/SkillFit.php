<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The required skills of a vacancy split by whether the preset that selected
 * it names them, as the stored evaluation decided, by display name.
 */
final readonly class SkillFit
{
    /**
     * @param  list<string>  $known
     * @param  list<string>  $missing
     */
    public function __construct(
        public string $presetName,
        public array $known,
        public array $missing,
    ) {}
}
