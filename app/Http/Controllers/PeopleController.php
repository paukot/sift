<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManagePeopleRequest;
use App\Http\Requests\StoreMemberRequest;
use App\Models\User;
use App\Models\UserAccounts;
use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The admin's accounts page. A generated password is flashed to the next view
 * of the page and nowhere else.
 */
class PeopleController extends Controller
{
    public function index(ManagePeopleRequest $request): Response
    {
        return Inertia::render('Settings/People', [
            'people' => User::withTrashed()->orderBy('created_at')->orderBy('id')->get()->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isAdmin' => $user->isAdmin(),
                'isDeactivated' => $user->trashed(),
                'urls' => $user->isAdmin() || $user->trashed() ? null : [
                    'password' => route('people.password', $user->id, absolute: false),
                    'destroy' => route('people.destroy', $user->id, absolute: false),
                ],
            ])->all(),
            'oneTimePassword' => $request->session()->get('oneTimePassword'),
            'urls' => ['store' => route('people.store', absolute: false)],
        ]);
    }

    public function store(StoreMemberRequest $request, UserAccounts $accounts): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        try {
            $created = $accounts->create($request->string('name')->toString(), $request->string('email')->toString(), UserRole::Member, $admin->timezone);
        } catch (InvalidArgumentException $refused) {
            return back()->withErrors(['email' => $refused->getMessage()]);
        }

        return $this->showingPassword($created['user'], $created['password'], 'Account created.');
    }

    public function resetPassword(ManagePeopleRequest $request, UserAccounts $accounts, string $user): RedirectResponse
    {
        $member = $this->member($user);

        return $this->showingPassword($member, $accounts->resetPassword($member), 'Password reset.');
    }

    public function destroy(ManagePeopleRequest $request, UserAccounts $accounts, string $user): RedirectResponse
    {
        $accounts->deactivate($this->member($user));

        return redirect()->route('people.index')->with('success', 'Account deactivated.');
    }

    /**
     * Only an active member can be changed here; the admin changes their own
     * password on the account page.
     */
    private function member(string $userId): User
    {
        return User::query()->where('role', UserRole::Member)->findOrFail($userId);
    }

    private function showingPassword(User $user, string $password, string $done): RedirectResponse
    {
        return redirect()
            ->route('people.index')
            ->with('oneTimePassword', ['email' => $user->email, 'password' => $password])
            ->with('success', $done);
    }
}
