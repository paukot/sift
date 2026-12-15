<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\PresetOwner;

/**
 * Finds the user that owns presets. Matching never reads the user model
 * itself: identity belongs to the application shell.
 */
interface PresetOwnerDirectory
{
    public function byEmail(string $email): ?PresetOwner;

    public function byUserId(string $userId): ?PresetOwner;
}
