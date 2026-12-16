<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTimezoneRequest;
use App\Models\User;
use App\Modules\Settings\Application\FollowOwnerTimezone;
use Illuminate\Http\RedirectResponse;

/**
 * Saves the timezone the owner reads times in. The collection window moves
 * with it while the two were the same, so "08:00" keeps meaning the owner's 08:00.
 */
class TimezoneController extends Controller
{
    public function __invoke(UpdateTimezoneRequest $request, FollowOwnerTimezone $followOwnerTimezone): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $previous = $user->timezone;
        $timezone = $request->string('timezone')->toString();

        $user->update(['timezone' => $timezone]);
        $windowMoved = $followOwnerTimezone($previous, $timezone);

        return back()->with('success', $windowMoved
            ? 'Timezone saved. The collection window moved with it.'
            : 'Timezone saved.');
    }
}
