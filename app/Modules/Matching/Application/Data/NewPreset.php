<?php

namespace App\Modules\Matching\Application\Data;

/**
 * A preset row to insert. It starts with no active version.
 */
final readonly class NewPreset
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $ownerUserId,
        public string $name,
        public ?string $description,
        public int $priority = 100,
        public ?string $templateCode = null,
    ) {}
}
