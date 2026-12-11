<?php

namespace App\Modules\Operations\Application;

use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\SourceCannotBeEnabled;
use App\Modules\Sources\Domain\UnknownSource;
use Psr\Log\LoggerInterface;

/**
 * The owner's switch for a source. Disabling always works and applies to the
 * next poll, queued ones included, because the poll reads the switch fresh.
 * Enabling needs an approving, unexpired policy.
 */
final readonly class ChangeSourceEnabled
{
    public function __construct(
        private SetSourceEnabled $setSourceEnabled,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SourceNotFound
     * @throws SourceActionRefused
     */
    public function __invoke(string $sourceCode, bool $enabled): void
    {
        try {
            ($this->setSourceEnabled)($sourceCode, $enabled);
        } catch (UnknownSource) {
            throw SourceNotFound::withCode($sourceCode);
        } catch (SourceCannotBeEnabled $refusal) {
            throw new SourceActionRefused($refusal->getMessage(), previous: $refusal);
        }

        $this->logger->info('operations.source.enabled_changed', ['source_code' => $sourceCode, 'enabled' => $enabled]);
    }
}
