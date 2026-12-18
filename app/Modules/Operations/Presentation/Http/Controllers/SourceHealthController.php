<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\SourceDetailQuery;
use App\Modules\Operations\Application\SourceHealthOverviewQuery;
use App\Modules\Operations\Application\SourceNotFound;
use App\Modules\Operations\Presentation\Http\Requests\ShowSourceRequest;
use App\Modules\Operations\Presentation\Http\SourceHealthPresenter;
use Inertia\Inertia;
use Inertia\Response;

final class SourceHealthController
{
    public function __construct(private readonly SourceHealthPresenter $presenter) {}

    public function index(SourceHealthOverviewQuery $overview): Response
    {
        $result = $overview();

        return Inertia::render('Operations/Sources/Index', [
            'counts' => $this->presenter->counts($result->counts),
            'sources' => array_map($this->presenter->row(...), $result->rows),
            'urls' => ['runAll' => route('operations.sources.runs.store-all', [], false)],
        ]);
    }

    public function show(ShowSourceRequest $request, SourceDetailQuery $detail, string $sourceCode): Response
    {
        try {
            $result = $detail($sourceCode, $request->pageSize(), $request->cursor());
        } catch (SourceNotFound) {
            abort(404);
        }

        return Inertia::render('Operations/Sources/Show', $this->presenter->detail($result));
    }
}
