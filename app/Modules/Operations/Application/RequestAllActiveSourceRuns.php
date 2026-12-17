<?php

namespace App\Modules\Operations\Application;

use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * The admin's "Run all active": asks for a manual run of every enabled source.
 * Each source goes through the same checks as its own "Run now", so a source the
 * policy, an unfinished poll or the cooldown holds back is reported, not forced.
 */
final readonly class RequestAllActiveSourceRuns
{
    public function __construct(
        private SourceCatalog $catalog,
        private RequestManualSourceRun $requestRun,
    ) {}

    /**
     * @return array{queued: list<string>, refused: list<string>} source names that were queued, and refusal messages
     */
    public function __invoke(): array
    {
        $queued = [];
        $refused = [];

        $active = array_filter($this->catalog->all(), static fn (SourceOverview $source): bool => $source->enabled);

        foreach ($active as $source) {
            try {
                ($this->requestRun)($source->code);
                $queued[] = $source->name;
            } catch (SourceActionRefused $refusal) {
                $refused[] = $refusal->getMessage();
            } catch (SourceNotFound) {
                continue;
            }
        }

        return ['queued' => $queued, 'refused' => $refused];
    }
}
