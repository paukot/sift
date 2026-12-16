<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The outcome of installing the templates for an account found by email. Either
 * the account does not exist, or a template was rejected (`violations`, typically
 * because the taxonomy has not been synced), or the installation ran.
 */
final readonly class OwnerTemplateInstallation
{
    /**
     * @param  array<string, list<string>>  $violations
     */
    private function __construct(
        public bool $ownerFound,
        public ?TemplateInstallation $installation,
        public array $violations,
    ) {}

    public static function ownerMissing(): self
    {
        return new self(false, null, []);
    }

    public static function installed(TemplateInstallation $installation): self
    {
        return new self(true, $installation, []);
    }

    /**
     * @param  array<string, list<string>>  $violations
     */
    public static function rejected(array $violations): self
    {
        return new self(true, null, $violations);
    }
}
