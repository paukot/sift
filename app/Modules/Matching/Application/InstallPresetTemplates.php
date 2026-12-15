<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Contracts\PresetTemplateSource;
use App\Modules\Matching\Application\Data\TemplateInstallation;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Installs the shipped preset templates for a tenant. It is idempotent: a
 * template the tenant already has is left exactly as it is, even when the
 * shipped file has since changed, because an installed preset's history is its
 * own immutable versions. Installed presets are NOT activated; the owner
 * previews and activates them deliberately.
 */
final readonly class InstallPresetTemplates
{
    public function __construct(
        private PresetTemplateSource $templates,
        private PresetRepository $presets,
        private CreatePreset $createPreset,
    ) {}

    public function __invoke(string $tenantId, string $ownerUserId): TemplateInstallation
    {
        $created = [];
        $existing = [];

        foreach ($this->templates->all() as $template) {
            if ($this->presets->findByTemplate($tenantId, $template->code) !== null) {
                $existing[] = $template->code;

                continue;
            }

            try {
                ($this->createPreset)($tenantId, $ownerUserId, $template->configuration, $template->description, $template->priority, $template->code);
                $created[] = $template->code;
            } catch (UniqueConstraintViolationException) {
                // A concurrent installer created it between the check and the insert.
                $existing[] = $template->code;
            }
        }

        return new TemplateInstallation($created, $existing);
    }
}
