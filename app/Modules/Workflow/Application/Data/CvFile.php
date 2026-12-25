<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * The PDF of a CV.
 */
final readonly class CvFile
{
    public function __construct(
        public string $name,
        public string $content,
    ) {}
}
