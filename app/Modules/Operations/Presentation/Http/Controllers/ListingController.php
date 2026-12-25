<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\BrowseListingsQuery;
use App\Modules\Operations\Application\DescribeApplicationTracking;
use App\Modules\Operations\Application\InspectListingQuery;
use App\Modules\Operations\Application\ListingNotFound;
use App\Modules\Operations\Presentation\Http\ListingPresenter;
use App\Modules\Operations\Presentation\Http\Requests\ListingsIndexRequest;
use Illuminate\Http\Request;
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
            sort: $request->sortKey(),
            direction: $request->sortDirection(),
            viewerId: (string) $request->user()?->getKey(),
            showBlocked: $request->showsBlocked(),
            minScore: $request->minScore(),
            perPage: $request->pageSize(),
        );

        return Inertia::render('Listings/Index', $this->presenter->index($result, [
            'source' => $request->sourceCode() ?? '',
            'status' => $request->lifecycleStatus() ?? '',
            'q' => $request->search() ?? '',
            'work_mode' => $request->workMode() ?? '',
            'seniority' => $request->seniority() ?? '',
            'has_salary' => $request->hasSalaryParam(),
            'show_blocked' => $request->showsBlocked() ? '1' : '',
            'min_score' => (string) ($request->minScore() ?? ''),
        ], array_filter(['sort' => $request->sortKey(), 'dir' => $request->sortDirection()])));
    }

    public function show(Request $request, InspectListingQuery $inspect, DescribeApplicationTracking $tracking, string $listing): Response
    {
        try {
            $detail = $inspect($listing, (string) $request->user()?->getKey());
        } catch (ListingNotFound) {
            abort(404);
        }

        return Inertia::render('Listings/Show', $this->presenter->show($detail, $tracking((string) $request->user()?->getKey())));
    }
}
