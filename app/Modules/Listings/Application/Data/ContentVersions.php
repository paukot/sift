<?php

namespace App\Modules\Listings\Application\Data;

/**
 * The versions of the code and rules that produced an observed listing. They
 * are stored on a snapshot for provenance and are NOT part of the content hash:
 * a parser or adapter bump alone never creates a snapshot.
 */
final readonly class ContentVersions
{
    public function __construct(
        public string $adapterVersion,
        public string $parserVersion,
        public string $normalizerVersion,
        public string $dictionaryVersion,
        public int $policyVersion,
    ) {}
}
