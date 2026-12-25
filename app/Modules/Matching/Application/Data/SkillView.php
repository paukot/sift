<?php

namespace App\Modules\Matching\Application\Data;

final readonly class SkillView
{
    public function __construct(
        public string $name,
        public string $requirement,
        public string $code = '',
    ) {}
}
