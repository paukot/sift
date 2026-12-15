<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\BrowseListingsQuery;
use App\Modules\Operations\Application\InspectListingQuery;
use App\Modules\Operations\Application\ListingNotFound;
use App\Modules\Operations\Presentation\Http\ListingPresenter;
use App\Modules\Operations\Presentation\Http\Requests\ListingsIndexRequest;
use Inertia\Inertia;
use Inertia\Response;

final class ListingController
{
    public function __construct(private readonly ListingPresenter $presenter) {}

    public function index(ListingsIndexRequest $request, BrowseListingsQuery $browse): Response
    {
        $result = $browse(
            sourceCode: $request->sourceCode(),
            status: $request->lifecycleStatus(),
            search: $request->search(),
            workMode: $request->workMode(),
            seniority: $request->seniority(),
            hasSalary: $request->hasSalary(),
            page: $request->pageNumber(),
        );

        return Inertia::render('Listings/Index', $this->presenter->index($result, [
            'source' => $request->sourceCode() ?? '',
            'status' => $request->lifecycleStatus() ?? '',
            'q' => $request->search() ?? '',
            'work_mode' => $request->workMode() ?? '',
            'seniority' => $request->seniority() ?? '',
            'has_salary' => $request->hasSalaryParam(),
        ]));
    }

    public function show(InspectListingQuery $inspect, string $listing): Response
    {
        try {
            $detail = $inspect($listing);
        } catch (ListingNotFound) {
            abort(404);
        }

        return Inertia::render('Listings/Show', $this->presenter->show($detail));
    }
}
