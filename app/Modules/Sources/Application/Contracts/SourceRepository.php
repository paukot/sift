<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\UnknownSource;

interface SourceRepository
{
    /**
     * @throws UnknownSource
     */
    public function setEnabled(string $sourceCode, bool $enabled): void;

    public function identityOf(string $sourceCode): ?SourceIdentity;

    /**
     * Every registered source, enabled or not, in a stable order.
     *
     * @return list<SourceIdentity>
     */
    public function all(): array;

    public function identityById(string $sourceId): ?SourceIdentity;

    /**
     * Codes of the sources whose kill switch is on, in a stable order.
     *
     * @return list<string>
     */
    public function enabledSourceCodes(): array;

    /**
     * @throws UnknownSource
     */
    public function setHealth(string $sourceCode, SourceHealth $health): void;

    /**
     * @throws UnknownSource
     */
    public function healthOf(string $sourceCode): SourceHealth;

    /**
     * @throws UnknownSource
     */
    public function circuitOf(string $sourceCode): CircuitSnapshot;

    /**
     * @throws UnknownSource
     */
    public function saveCircuit(string $sourceCode, CircuitSnapshot $circuit): void;
}
