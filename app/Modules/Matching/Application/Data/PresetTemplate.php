<?php

namespace App\Modules\Matching\Application\Data;

/**
 * A preset shipped with the application: a stable code, a description and the
 * untyped configuration document that installation validates like any other.
 */
final readonly class PresetTemplate
{
    /**
     * @param  array<array-key, mixed>  $configuration
     */
    public function __construct(
        public string $code,
        public string $description,
        public int $priority,
        public array $configuration,
    ) {}
}
