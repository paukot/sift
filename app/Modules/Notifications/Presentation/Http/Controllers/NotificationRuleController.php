<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\ChannelConfigurationInvalid;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Application\DeleteNotificationRule;
use App\Modules\Notifications\Application\RuleNotFound;
use App\Modules\Notifications\Application\UpdateNotificationRule;
use App\Modules\Notifications\Presentation\Http\Requests\StoreRuleRequest;
use App\Modules\Notifications\Presentation\Http\Requests\UpdateRuleRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotificationRuleController
{
    public function store(StoreRuleRequest $request, CreateNotificationRule $create): RedirectResponse
    {
        try {
            $create(
                userId: $request->userId(),
                channelId: (string) $request->validated('channel_id'),
                rolePresetId: is_string($request->validated('role_preset_id')) ? $request->validated('role_preset_id') : null,
                eventTypes: $request->eventTypes(),
                minScore: (int) $request->validated('min_score'),
                deliveryMode: $request->deliveryMode(),
                digestHour: (int) $request->validated('digest_hour'),
                quietHoursEnabled: (bool) $request->validated('quiet_hours_enabled'),
                quietHoursStart: (string) $request->validated('quiet_hours_start'),
                quietHoursEnd: (string) $request->validated('quiet_hours_end'),
                quietHoursTimezone: (string) $request->validated('quiet_hours_timezone'),
                maxImmediatePerHour: (int) $request->validated('max_immediate_per_hour'),
                maxImmediatePerDay: (int) $request->validated('max_immediate_per_day'),
                materialChangeCooldownMinutes: (int) $request->validated('material_change_cooldown_minutes'),
                enabled: (bool) ($request->validated('enabled') ?? true),
            );
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        return redirect()->route('notifications.index')->with('success', 'Notification rule created.');
    }

    public function update(UpdateRuleRequest $request, UpdateNotificationRule $update, string $rule): RedirectResponse
    {
        try {
            $update(
                userId: $request->userId(),
                ruleId: $rule,
                channelId: (string) $request->validated('channel_id'),
                rolePresetId: is_string($request->validated('role_preset_id')) ? $request->validated('role_preset_id') : null,
                eventTypes: $request->eventTypes(),
                minScore: (int) $request->validated('min_score'),
                deliveryMode: $request->deliveryMode(),
                digestHour: (int) $request->validated('digest_hour'),
                quietHoursEnabled: (bool) $request->validated('quiet_hours_enabled'),
                quietHoursStart: (string) $request->validated('quiet_hours_start'),
                quietHoursEnd: (string) $request->validated('quiet_hours_end'),
                quietHoursTimezone: (string) $request->validated('quiet_hours_timezone'),
                maxImmediatePerHour: (int) $request->validated('max_immediate_per_hour'),
                maxImmediatePerDay: (int) $request->validated('max_immediate_per_day'),
                materialChangeCooldownMinutes: (int) $request->validated('material_change_cooldown_minutes'),
                enabled: (bool) ($request->validated('enabled') ?? true),
            );
        } catch (RuleNotFound) {
            abort(404);
        } catch (ChannelConfigurationInvalid $invalid) {
            return back()->with('error', $invalid->getMessage());
        }

        return redirect()->route('notifications.index')->with('success', 'Notification rule updated.');
    }

    public function destroy(Request $request, DeleteNotificationRule $delete, string $rule): RedirectResponse
    {
        try {
            $delete((string) $request->user()?->getKey(), $rule);
        } catch (RuleNotFound) {
            abort(404);
        }

        return redirect()->route('notifications.index')->with('success', 'Notification rule deleted.');
    }
}
