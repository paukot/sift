<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Trigger emitted inside the matching transaction when a cluster qualifies for a user's preset.
 */
final readonly class MatchNotificationTrigger
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $userId,
        public string $clusterId,
        public string $presetId,
        public string $presetVersionId,
        public string $presetName,
        public int $score,
        public array $reasons,
        public bool $hasMaterialChange = false,
        public string $changeEventVersion = '1',
    ) {}
}
