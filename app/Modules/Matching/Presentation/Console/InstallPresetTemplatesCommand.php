<?php

namespace App\Modules\Matching\Presentation\Console;

use App\Modules\Matching\Application\InstallTemplatesForOwner;
use Illuminate\Console\Command;

/**
 * Installs the shipped preset templates for one account. Safe to run again: a
 * template that is already installed is left alone. Run `taxonomy:sync` first,
 * because a template refers to taxonomy codes that must exist.
 */
final class InstallPresetTemplatesCommand extends Command
{
    protected $signature = 'presets:install-templates {--email= : Email of the account, default the configured admin}';

    protected $description = 'Install the shipped matching preset templates for an account, without activating them';

    public function handle(InstallTemplatesForOwner $install): int
    {
        $email = $this->option('email');
        $result = $install(is_string($email) && $email !== '' ? $email : config()->string('sift.admin.email'));

        if (! $result->ownerFound) {
            $this->components->error('There is no account with that email. Run the admin seeder first.');

            return self::FAILURE;
        }

        if ($result->installation === null) {
            $this->components->error('A template was rejected. Run taxonomy:sync and try again.');

            foreach ($result->violations as $path => $messages) {
                $this->line("  {$path}: ".implode('; ', $messages));
            }

            return self::FAILURE;
        }

        foreach ($result->installation->created as $code) {
            $this->components->info("Installed {$code} (inactive).");
        }

        foreach ($result->installation->existing as $code) {
            $this->components->info("Already installed: {$code}.");
        }

        return self::SUCCESS;
    }
}
