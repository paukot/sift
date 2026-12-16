<?php

namespace App\Modules\Settings\Presentation\Http\Controllers;

use App\Modules\Settings\Application\Data\SettingsGroupView;
use App\Modules\Settings\Application\GetSettingsOverview;
use App\Modules\Settings\Application\SettingsForm;
use App\Modules\Settings\Application\UpdateSettings;
use App\Modules\Settings\Presentation\Http\Requests\UpdateSettingsRequest;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController
{
    public function index(GetSettingsOverview $overview): Response
    {
        return Inertia::render('Settings/Index', [
            'groups' => array_map(static fn (SettingsGroupView $group): array => [
                ...get_object_vars($group),
                'settings' => array_map(get_object_vars(...), $group->settings),
                'url' => route('settings.update', $group->key, false),
            ], $overview()),
            'discordTestUrl' => route('settings.discord.test', absolute: false),
            'presetsUrl' => route('presets.index', absolute: false),
            'timezoneUrl' => route('settings.timezone', absolute: false),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(UpdateSettingsRequest $request, SettingsForm $form, UpdateSettings $update): RedirectResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        /** @var list<string> $reset */
        $reset = array_values($validated['reset'] ?? []);

        $changed = $update($request->group(), $form->values($request->group(), $validated), $reset);

        return back()->with('success', $changed === [] ? 'Nothing changed.' : 'Settings saved. They apply from the next run.');
    }
}
