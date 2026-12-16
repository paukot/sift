<?php

namespace App\Models;

use App\Modules\Matching\Application\InstallTemplatesForOwner;
use App\Modules\Settings\Application\FollowOwnerTimezone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creating and changing accounts (ADR 0012). Each person has a tenant of their
 * own, so presets and blocked companies are never shared.
 */
final readonly class UserAccounts
{
    private const GENERATED_PASSWORD_LENGTH = 20;

    public function __construct(
        private InstallTemplatesForOwner $installTemplates,
        private FollowOwnerTimezone $followOwnerTimezone,
    ) {}

    /**
     * The new account gets the preset templates, not yet active.
     *
     * @return array{user: User, password: string} the password is not readable again
     *
     * @throws InvalidArgumentException when the email already belongs to an account, deactivated ones included
     */
    public function create(string $name, string $email, UserRole $role, string $timezone): array
    {
        $email = mb_strtolower(trim($email));

        if (User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw new InvalidArgumentException('An account with this email already exists.');
        }

        $password = $this->generatePassword();

        $user = DB::transaction(function () use ($name, $email, $role, $timezone, $password): User {
            $tenant = Tenant::query()->create(['name' => $name, 'mode' => TenantMode::Personal]);
            $user = new User([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'locale' => config()->string('sift.owner.locale'),
                'timezone' => $timezone,
            ]);
            $user->forceFill(['role' => $role])->save();

            return $user;
        });

        ($this->installTemplates)($user->email);

        return ['user' => $user, 'password' => $password];
    }

    /**
     * Gives the account a new password and signs it out everywhere.
     *
     * @return string the new password, not readable again
     */
    public function resetPassword(User $user): string
    {
        $password = $this->generatePassword();
        $this->replacePassword($user, $password);
        $this->signOut($user);

        return $password;
    }

    /**
     * The user changing their own password; their other sessions end.
     */
    public function changePassword(User $user, string $password, string $currentSessionId): void
    {
        $this->replacePassword($user, $password);
        $this->signOut($user, $currentSessionId);
    }

    /**
     * Ends the account's access. Its data stays, but its presets stop matching
     * and nothing more is sent to it.
     */
    public function deactivate(User $user): void
    {
        DB::transaction(function () use ($user): void {
            DB::table('notification_channels')->where('user_id', $user->id)->update(['enabled' => false]);
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            $user->delete();
        });

        $this->signOut($user);
    }

    /**
     * @return bool whether the collection window moved with the owner's timezone
     */
    public function changeTimezone(User $user, string $timezone): bool
    {
        $previous = $user->timezone;
        $user->update(['timezone' => $timezone]);

        // The collection window is a global setting: only the owner's timezone moves it.
        return $user->isOwner() && ($this->followOwnerTimezone)($previous, $timezone);
    }

    private function generatePassword(): string
    {
        return Str::password(self::GENERATED_PASSWORD_LENGTH, symbols: false);
    }

    private function replacePassword(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
    }

    private function signOut(User $user, ?string $exceptSessionId = null): void
    {
        DB::table(config()->string('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
