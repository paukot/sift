<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\ClusterNotFound;
use App\Modules\Matching\Application\InspectCluster;
use App\Modules\Matching\Presentation\Http\ClusterPresenter;
use App\Modules\Matching\Presentation\Http\Requests\ClusterPageRequest;
use Inertia\Inertia;
use Inertia\Response;

final class ClusterController
{
    public function __construct(private readonly ClusterPresenter $presenter) {}

    public function show(ClusterPageRequest $request, InspectCluster $inspect, string $cluster): Response
    {
        try {
            $detail = $inspect($cluster, (string) $request->user()?->getKey());
        } catch (ClusterNotFound) {
            abort(404);
        }

        return Inertia::render('Clusters/Show', $this->presenter->show($detail, $request->feedQuery()));
    }
}
