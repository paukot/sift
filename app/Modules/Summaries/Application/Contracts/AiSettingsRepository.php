<?php

namespace App\Modules\Summaries\Application\Contracts;

/**
 * The user's own switch for third-party AI processing. Off until the user
 * turns it on.
 */
interface AiSettingsRepository
{
    public function isEnabled(string $userId): bool;

    /**
     * Listings are shared market data, so work on one is allowed while any user
     * has AI switched on. Sift has a single owner.
     */
    public function isEnabledForAnyUser(): bool;

    public function setEnabled(string $userId, bool $enabled): void;
}
