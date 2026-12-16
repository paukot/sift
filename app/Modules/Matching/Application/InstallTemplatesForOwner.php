<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetOwnerDirectory;
use App\Modules\Matching\Application\Data\OwnerTemplateInstallation;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;

/**
 * Installs the shipped templates for the account with the given email. It turns
 * the two expected failures, an unknown account and a template that the current
 * taxonomy rejects, into a result a command can report without handling
 * domain exceptions itself.
 */
final readonly class InstallTemplatesForOwner
{
    public function __construct(
        private PresetOwnerDirectory $owners,
        private InstallPresetTemplates $install,
    ) {}

    public function __invoke(string $ownerEmail): OwnerTemplateInstallation
    {
        $owner = $this->owners->byEmail(mb_strtolower($ownerEmail));

        if ($owner === null) {
            return OwnerTemplateInstallation::ownerMissing();
        }

        try {
            return OwnerTemplateInstallation::installed(($this->install)($owner->tenantId, $owner->userId));
        } catch (InvalidPresetConfiguration $exception) {
            return OwnerTemplateInstallation::rejected($exception->violations);
        }
    }
}
