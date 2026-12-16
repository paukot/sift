<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\CancelSourcePendingWork;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\SourceCannotBeEnabled;
use App\Modules\Sources\Domain\UnknownSource;
use Psr\Log\LoggerInterface;

/**
 * The admin's switch for a source. Disabling always works and applies to the
 * next poll, queued ones included, because the poll reads the switch fresh.
 * Active fetch tasks are also cancelled immediately. Enabling needs an
 * approving, unexpired policy.
 */
final readonly class ChangeSourceEnabled
{
    public function __construct(
        private SetSourceEnabled $setSourceEnabled,
        private SourceRepository $sources,
        private CancelSourcePendingWork $cancelPendingWork,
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

        if (! $enabled) {
            $identity = $this->sources->identityOf($sourceCode);

            if ($identity !== null) {
                ($this->cancelPendingWork)($identity->id);
            }
        }

        $this->logger->info('operations.source.enabled_changed', ['source_code' => $sourceCode, 'enabled' => $enabled]);
    }
}
