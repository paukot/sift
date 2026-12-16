<?php

namespace App\Modules\Settings\Application;

use Illuminate\Contracts\Config\Repository;

/**
 * Keeps the collection window in the owner's timezone: when the owner's
 * timezone changes and the window was in the old one, the window moves to the
 * new one, which publishes new policy versions. A window the owner set to
 * another timezone on purpose is left alone.
 */
final readonly class FollowOwnerTimezone
{
    private const WINDOW_TIMEZONE_FIELD = 'collection_window_timezone';

    private const WINDOW_TIMEZONE_KEY = 'sift.collection.window.timezone';

    public function __construct(
        private ApplyStoredSettings $apply,
        private UpdateSettings $update,
        private Repository $config,
    ) {}

    /**
     * @return bool Whether the collection window moved.
     */
    public function __invoke(string $previousTimezone, string $timezone): bool
    {
        ($this->apply)();

        if ($previousTimezone === $timezone || $this->config->get(self::WINDOW_TIMEZONE_KEY) !== $previousTimezone) {
            return false;
        }

        ($this->update)('collection', [self::WINDOW_TIMEZONE_FIELD => $timezone], []);

        return true;
    }
}
