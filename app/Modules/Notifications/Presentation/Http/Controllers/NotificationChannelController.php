<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\ChannelConfigurationInvalid;
use App\Modules\Notifications\Application\ChannelNotFound;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\DeleteNotificationChannel;
use App\Modules\Notifications\Application\ResendDiscordVerification;
use App\Modules\Notifications\Application\SendTestNotification;
use App\Modules\Notifications\Application\UpdateNotificationChannel;
use App\Modules\Notifications\Application\VerifyDiscordChannel;
use App\Modules\Notifications\Presentation\Http\Requests\StoreChannelRequest;
use App\Modules\Notifications\Presentation\Http\Requests\UpdateChannelRequest;
use App\Modules\Notifications\Presentation\Http\Requests\VerifyChannelRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotificationChannelController
{
    public function store(StoreChannelRequest $request, CreateNotificationChannel $create): RedirectResponse
    {
        try {
            $result = $create(
                userId: $request->userId(),
                type: $request->channelType(),
                name: (string) $request->validated('name'),
                discordUserId: is_string($request->validated('discord_user_id')) ? $request->validated('discord_user_id') : null,
                webhookUrl: is_string($request->validated('webhook_url')) ? $request->validated('webhook_url') : null,
                fallbackChannelId: is_string($request->validated('fallback_channel_id')) ? $request->validated('fallback_channel_id') : null,
                enabled: (bool) ($request->validated('enabled') ?? true),
            );
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        if (! $result->verificationDelivered) {
            return redirect()
                ->route('notifications.index')
                ->with('error', 'Channel saved, but verification DM could not be delivered: '.($result->verificationError ?? 'check Discord privacy settings or configure a webhook fallback.'));
        }

        $message = $result->channel->isVerified()
            ? 'Notification channel created and verified.'
            : 'Notification channel created. Enter the verification code sent to your Discord DM.';

        return redirect()->route('notifications.index')->with('success', $message);
    }

    public function update(UpdateChannelRequest $request, UpdateNotificationChannel $update, string $channel): RedirectResponse
    {
        try {
            $update(
                userId: $request->userId(),
                channelId: $channel,
                name: (string) $request->validated('name'),
                enabled: (bool) $request->validated('enabled'),
                fallbackChannelId: is_string($request->validated('fallback_channel_id')) ? $request->validated('fallback_channel_id') : null,
                webhookUrl: is_string($request->validated('webhook_url')) ? $request->validated('webhook_url') : null,
            );
        } catch (ChannelNotFound) {
            abort(404);
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        return redirect()->route('notifications.index')->with('success', 'Channel settings updated.');
    }

    public function destroy(Request $request, DeleteNotificationChannel $delete, string $channel): RedirectResponse
    {
        try {
            $delete((string) $request->user()?->getKey(), $channel);
        } catch (ChannelNotFound) {
            abort(404);
        }

        return redirect()->route('notifications.index')->with('success', 'Notification channel deleted.');
    }

    public function verify(VerifyChannelRequest $request, VerifyDiscordChannel $verify, string $channel): RedirectResponse
    {
        try {
            $verify($request->userId(), $channel, (string) $request->validated('code'));
        } catch (ChannelNotFound) {
            abort(404);
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        return redirect()->route('notifications.index')->with('success', 'Discord DM channel verified.');
    }

    public function resendVerification(Request $request, ResendDiscordVerification $resend, string $channel): RedirectResponse
    {
        try {
            $result = $resend((string) $request->user()?->getKey(), $channel);
        } catch (ChannelNotFound) {
            abort(404);
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        if (! $result->verificationDelivered) {
            return redirect()
                ->route('notifications.index')
                ->with('error', 'Verification DM failed: '.($result->verificationError ?? 'check DM settings.'));
        }

        return redirect()->route('notifications.index')->with('success', 'New verification code sent to Discord DM.');
    }

    public function test(Request $request, SendTestNotification $sendTest, string $channel): RedirectResponse
    {
        try {
            $result = $sendTest(
                userId: (string) $request->user()?->getKey(),
                channelId: $channel,
                notificationsUrl: route('notifications.index'),
            );
        } catch (ChannelNotFound) {
            abort(404);
        }

        if (! $result->delivered) {
            return redirect()
                ->route('notifications.index')
                ->with('error', 'Test delivery failed: '.($result->outbox->lastErrorMessage ?? 'check channel configuration.'));
        }

        return redirect()->route('notifications.index')->with('success', 'Test notification delivered.');
    }
}
