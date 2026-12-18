<?php

namespace App\Modules\Notifications\Presentation\Http\Controllers;

use App\Modules\Notifications\Application\GetNotificationsOverview;
use App\Modules\Notifications\Presentation\Http\NotificationsPresenter;
use App\Modules\Notifications\Presentation\Http\Requests\NotificationsIndexRequest;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationsController
{
    public function __invoke(
        NotificationsIndexRequest $request,
        GetNotificationsOverview $overview,
        NotificationsPresenter $presenter,
    ): Response {
        $view = $overview((string) $request->user()?->getKey(), $request->pageNumber(), $request->pageSize());

        return Inertia::render('Notifications/Index', $presenter->index($view));
    }
}
