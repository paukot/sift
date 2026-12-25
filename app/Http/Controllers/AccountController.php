<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Models\User;
use App\Models\UserAccounts;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's own name, timezone, follow-up habit and password.
 */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Account/Show', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'timezone' => $user->timezone, 'followUpDays' => $user->follow_up_days],
            'timezones' => DateTimeZone::listIdentifiers(),
            'urls' => [
                'update' => route('account.update', absolute: false),
                'password' => route('account.password', absolute: false),
            ],
        ]);
    }

    public function update(UpdateAccountRequest $request, UserAccounts $accounts): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update([
            'name' => $request->string('name')->toString(),
            'follow_up_days' => $request->filled('follow_up_days') ? $request->integer('follow_up_days') : null,
        ]);
        $windowMoved = $accounts->changeTimezone($user, $request->string('timezone')->toString());

        return back()->with('success', $windowMoved ? 'Account saved. The collection window moved with your timezone.' : 'Account saved.');
    }

    public function password(ChangePasswordRequest $request, UserAccounts $accounts): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->session()->regenerate();
        $accounts->changePassword($user, $request->string('password')->toString(), $request->session()->getId());

        return back()->with('success', 'Password changed. Your other devices have been signed out.');
    }
}
