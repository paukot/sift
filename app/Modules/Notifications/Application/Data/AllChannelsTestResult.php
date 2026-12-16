<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Outcome of testing every channel of one user. In test mode nothing is
 * attempted and the lists stay empty.
 */
final readonly class AllChannelsTestResult
{
    /**
     * @param  list<string>  $delivered  channel names
     * @param  list<array{name: string, reason: string}>  $failed
     * @param  list<array{name: string, reason: string}>  $skipped
     */
    public function __construct(
        public bool $testMode = false,
        public array $delivered = [],
        public array $failed = [],
        public array $skipped = [],
    ) {}
}
