<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\GetNotificationsOverview;
use App\Modules\Notifications\Presentation\Http\NotificationsPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationsController
{
    public function __invoke(
        Request $request,
        GetNotificationsOverview $overview,
        NotificationsPresenter $presenter,
    ): Response {
        $view = $overview((string) $request->user()?->getKey());

        return Inertia::render('Notifications/Index', $presenter->index($view));
    }
}
