<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTimezoneRequest;
use App\Models\User;
use App\Models\UserAccounts;
use Illuminate\Http\RedirectResponse;

/**
 * Saves the timezone the user reads times in. The collection window moves with
 * the admin's while the two were the same, so "08:00" keeps meaning the
 * admin's 08:00.
 */
class TimezoneController extends Controller
{
    public function __invoke(UpdateTimezoneRequest $request, UserAccounts $accounts): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $windowMoved = $accounts->changeTimezone($user, $request->string('timezone')->toString());

        return back()->with('success', $windowMoved
            ? 'Timezone saved. The collection window moved with it.'
            : 'Timezone saved.');
    }
}
