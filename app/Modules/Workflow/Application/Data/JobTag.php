<?php

namespace App\Modules\Workflow\Application\Data;

final readonly class JobTag
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
