<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\BrowseQuarantineQuery;
use App\Modules\Operations\Application\DiscardQuarantinedItem;
use App\Modules\Operations\Application\QuarantinedRecordNotFound;
use App\Modules\Operations\Presentation\Http\QuarantinePresenter;
use App\Modules\Operations\Presentation\Http\Requests\DiscardQuarantineRequest;
use App\Modules\Operations\Presentation\Http\Requests\QuarantineIndexRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class QuarantineController
{
    public function __construct(private readonly QuarantinePresenter $presenter) {}

    public function index(QuarantineIndexRequest $request, BrowseQuarantineQuery $browse): Response
    {
        $result = $browse(
            sourceCode: $request->sourceCode(),
            page: $request->pageNumber(),
            perPage: $request->pageSize(),
        );

        return Inertia::render(
            'Operations/Quarantine',
            $this->presenter->index($result, $request->sourceCode()),
        );
    }

    public function discard(
        DiscardQuarantineRequest $request,
        DiscardQuarantinedItem $discard,
        string $record,
    ): RedirectResponse {
        $actorId = (string) ($request->user()?->getKey() ?? 'admin');

        try {
            $discarded = $discard($record, $request->note(), $actorId);
        } catch (QuarantinedRecordNotFound) {
            abort(404);
        }

        if (! $discarded) {
            return back()->with('error', 'This quarantine record is already closed.');
        }

        return back()->with('success', 'Quarantine record discarded.');
    }
}
