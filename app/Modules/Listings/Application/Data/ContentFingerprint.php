<?php

namespace App\Modules\Listings\Application\Data;

/**
 * The normalized, hashable content of a listing: the canonical payload, the
 * hash of its canonical JSON and the hash scheme version.
 */
final readonly class ContentFingerprint
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $hash,
        public string $hashVersion,
        public array $payload,
    ) {}
}
