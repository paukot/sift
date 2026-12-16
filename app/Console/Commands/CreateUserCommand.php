<?php

namespace App\Console\Commands;

use App\Models\UserAccounts;
use App\Models\UserRole;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Creates an account and prints its password once. Sift sends no email, so the
 * password is handed over by whoever runs this.
 */
class CreateUserCommand extends Command
{
    protected $signature = 'users:create
        {email : The email address to sign in with}
        {--name= : The name shown in the app; the part before the @ when left out}
        {--member : A member, who cannot operate sources or global settings}';

    protected $description = 'Create an account and print its one-time password';

    public function handle(UserAccounts $accounts): int
    {
        $email = (string) $this->argument('email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('That is not an email address.');

            return self::FAILURE;
        }

        $role = $this->option('member') ? UserRole::Member : UserRole::Admin;

        if ($role === UserRole::Admin && ! $this->confirm('Without --member this account can operate sources and global settings. Create another admin?')) {
            $this->line('Nothing was created. Add --member to create a member.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));

        try {
            $created = $accounts->create($name !== '' ? $name : (string) strstr($email, '@', true), $email, $role, config()->string('sift.admin.timezone'));
        } catch (InvalidArgumentException $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->info("Created {$role->value} {$created['user']->email}.");
        $this->line("Password (shown only now): {$created['password']}");

        return self::SUCCESS;
    }
}
