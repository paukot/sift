<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use App\Models\TenantMode;
use App\Models\User;
use App\Models\UserRole;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Creating, resetting and deactivating accounts, and each user's own account
 * page (ADR 0012).
 */
class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test', 'timezone' => 'Europe/Warsaw']);
    }

    /**
     * @return array{email: string, password: string}
     */
    private function addMember(string $email = 'friend@sift.test'): array
    {
        $this->actingAs($this->admin)
            ->post(route('people.store'), ['name' => 'Friend', 'email' => $email])
            ->assertRedirect(route('people.index'));

        return session('oneTimePassword');
    }

    private function member(string $email = 'friend@sift.test'): User
    {
        return User::withTrashed()->where('email', $email)->firstOrFail();
    }

    public function test_the_admin_adds_a_member_with_a_tenant_templates_and_a_password_shown_once(): void
    {
        $shown = $this->addMember('Friend@Sift.test');
        $member = $this->member();

        $this->assertSame('friend@sift.test', $shown['email']);
        $this->assertTrue(Hash::check($shown['password'], $member->password));
        $this->assertSame(UserRole::Member, $member->role);
        $this->assertSame(TenantMode::Personal, Tenant::query()->findOrFail($member->tenant_id)->mode);
        $this->assertNotSame($this->admin->tenant_id, $member->tenant_id);
        $this->assertSame('Europe/Warsaw', $member->timezone);
        $this->assertGreaterThan(0, RolePresetRecord::query()->where('owner_user_id', $member->id)->count());
        $this->assertSame(0, RolePresetRecord::query()->where('owner_user_id', $member->id)->whereNotNull('active_version_id')->count());

        $this->get(route('people.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('oneTimePassword.password', $shown['password'])
            ->has('people', 2)
        );
        $this->get(route('people.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('oneTimePassword', null));

        $this->post(route('logout'));
        $this->post(route('login.store'), $shown)->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($member);
    }

    public function test_an_email_already_in_use_is_refused(): void
    {
        $this->addMember();

        $this->post(route('people.store'), ['name' => 'Again', 'email' => 'FRIEND@sift.test'])->assertSessionHasErrors('email');
        $this->assertSame(2, User::query()->count());
    }

    public function test_resetting_a_password_signs_the_member_out(): void
    {
        $old = $this->addMember();
        $member = $this->member();
        $this->signedInSession($member);

        $this->post(route('people.password', $member->id))->assertRedirect(route('people.index'));
        $new = session('oneTimePassword')['password'];

        $this->assertNotSame($old['password'], $new);
        $this->assertTrue(Hash::check($new, $member->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $member->id]);
    }

    public function test_a_deactivated_member_cannot_sign_in_and_their_presets_stop_matching(): void
    {
        $shown = $this->addMember();
        $member = $this->member();
        $this->signedInSession($member);
        $version = app(CreatePreset::class)($member->tenant_id, $member->id, [
            'name' => 'Friend preset',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->assertCount(1, app(PresetRepository::class)->activeVersions());

        $this->delete(route('people.destroy', $member->id))->assertRedirect(route('people.index'));

        $this->assertSoftDeleted($member);
        $this->assertDatabaseMissing('sessions', ['user_id' => $member->id]);
        $this->assertSame([], app(PresetRepository::class)->activeVersions());

        $this->post(route('logout'));
        $this->post(route('login.store'), $shown)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_admin_account_cannot_be_reset_or_deactivated_from_the_people_page(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('people.password', $this->admin->id))->assertNotFound();
        $this->delete(route('people.destroy', $this->admin->id))->assertNotFound();
        $this->assertNotSoftDeleted($this->admin);
    }

    public function test_a_user_changes_their_own_password_only_with_the_current_one(): void
    {
        $member = User::factory()->create(['password' => 'the-old-password']);
        $this->actingAs($member);
        $fields = ['password' => 'a-new-password-123', 'password_confirmation' => 'a-new-password-123'];

        $this->put(route('account.password'), ['current_password' => 'wrong', ...$fields])->assertSessionHasErrors('current_password');
        $this->put(route('account.password'), ['current_password' => 'the-old-password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put(route('account.password'), ['current_password' => 'the-old-password', ...$fields])->assertSessionHas('success');

        $this->assertTrue(Hash::check('a-new-password-123', $member->refresh()->password));
        $this->assertAuthenticatedAs($member);
    }

    public function test_a_user_changes_their_name_timezone_and_follow_up_habit(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member);

        $this->put(route('account.update'), ['name' => 'New Name', 'timezone' => 'Europe/Berlin', 'follow_up_days' => 10])->assertSessionHas('success');

        $this->assertSame(['New Name', 'Europe/Berlin', 10], [$member->refresh()->name, $member->timezone, $member->follow_up_days]);

        $this->put(route('account.update'), ['name' => 'New Name', 'timezone' => 'Europe/Berlin', 'follow_up_days' => null])->assertSessionHas('success');
        $this->assertNull($member->refresh()->follow_up_days);

        $this->put(route('account.update'), ['name' => 'New Name', 'timezone' => 'Europe/Berlin', 'follow_up_days' => 0])->assertSessionHasErrors('follow_up_days');
    }

    public function test_the_command_creates_a_member_and_prints_the_password_once(): void
    {
        $this->assertSame(0, Artisan::call('users:create', ['email' => 'cli@sift.test', '--member' => true]));
        $output = Artisan::output();

        $this->assertSame(1, preg_match('/Password \(shown only now\): (\S+)/', $output, $matches));
        $member = $this->member('cli@sift.test');
        $this->assertSame(['cli', UserRole::Member], [$member->name, $member->role]);
        $this->assertTrue(Hash::check($matches[1] ?? '', $member->password));
    }

    public function test_the_command_asks_before_creating_another_admin(): void
    {
        $command = $this->artisan('users:create', ['email' => 'second@sift.test']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsConfirmation('Without --member this account can operate sources and global settings. Create another admin?', 'no')
            ->assertFailed()
            ->run();

        $this->assertDatabaseMissing('users', ['email' => 'second@sift.test']);
    }

    public function test_seeding_the_configured_admin_gives_the_admin_role(): void
    {
        config(['sift.admin.email' => 'seeded@sift.test']);

        $this->seed(AdminSeeder::class);

        $this->assertSame(UserRole::Admin, $this->member('seeded@sift.test')->role);
    }

    /**
     * A stored session of the user, as their own browser would have one.
     */
    private function signedInSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => 'session-of-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }
}
