<?php

namespace App\Modules\Summaries\Application\Data;

/**
 * Which provider and model would answer right now, known without building the
 * provider or touching its key.
 */
final readonly class ProviderProfile
{
    public function __construct(
        public string $provider,
        public string $model,
        public string $promptVersion,
        public bool $configured,
        public bool $fake,
    ) {}
}
