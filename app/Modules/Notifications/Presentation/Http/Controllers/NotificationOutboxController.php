<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\OutboxItemNotFound;
use App\Modules\Notifications\Application\RetryOutboxItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotificationOutboxController
{
    public function retry(Request $request, RetryOutboxItem $retry, string $outbox): RedirectResponse
    {
        try {
            $retry((string) $request->user()?->getKey(), $outbox);
        } catch (OutboxItemNotFound) {
            abort(404);
        }

        return redirect()->route('notifications.index')->with('success', 'Notification re-queued for delivery.');
    }
}
