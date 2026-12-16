<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\Data\AllChannelsTestResult;
use App\Modules\Notifications\Application\SendTestToAllChannels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The "Send test message" button of the Discord settings.
 */
final class TestAllChannelsController
{
    public function __invoke(Request $request, SendTestToAllChannels $sendTests): RedirectResponse
    {
        $result = $sendTests((string) $request->user()?->getKey(), route('notifications.index'));
        $succeeded = $result->delivered !== [] && $result->failed === [];

        return back()->with($succeeded ? 'success' : 'error', $this->message($result));
    }

    private function message(AllChannelsTestResult $result): string
    {
        if ($result->testMode) {
            return 'Test mode is on, so nothing was sent to Discord. Turn it off, save, and try again.';
        }

        $sentences = [];

        if ($result->delivered !== []) {
            $sentences[] = 'Test message sent to '.implode(', ', $result->delivered).'.';
        }

        foreach ($result->failed as $channel) {
            $sentences[] = "{$channel['name']} failed: {$channel['reason']}";
        }

        if ($result->delivered === [] && $result->failed === []) {
            $sentences[] = 'No channel to test. Add and verify a Discord channel on the Notifications page.';
        }

        if ($result->skipped !== []) {
            $skipped = array_map(static fn (array $channel): string => "{$channel['name']} ({$channel['reason']})", $result->skipped);
            $sentences[] = 'Skipped: '.implode(', ', $skipped).'.';
        }

        return implode(' ', $sentences);
    }
}
