<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\UnknownSource;

/**
 * Records what ingestion observed about a source. It never changes the kill
 * switch or the policy: an incident is a signal for the admin, who decides.
 */
final readonly class RecordSourceHealth
{
    public function __construct(private SourceRepository $sources) {}

    /**
     * @throws UnknownSource
     */
    public function __invoke(string $sourceCode, SourceHealth $health): void
    {
        $this->sources->setHealth($sourceCode, $health);
    }
}
