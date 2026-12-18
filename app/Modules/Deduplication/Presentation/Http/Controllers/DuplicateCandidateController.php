<?php

namespace App\Modules\Deduplication\Presentation\Http\Controllers;

use App\Modules\Deduplication\Application\BrowseDuplicateCandidates;
use App\Modules\Deduplication\Application\CandidateNotFound;
use App\Modules\Deduplication\Application\ConfirmDuplicateSame;
use App\Modules\Deduplication\Application\DeduplicationRejected;
use App\Modules\Deduplication\Application\InspectDuplicateCandidate;
use App\Modules\Deduplication\Application\RejectDuplicatePair;
use App\Modules\Deduplication\Application\SkipDuplicateCandidate;
use App\Modules\Deduplication\Presentation\Http\DuplicatesPresenter;
use App\Modules\Deduplication\Presentation\Http\Requests\ConfirmDuplicateRequest;
use App\Modules\Deduplication\Presentation\Http\Requests\DuplicateIndexRequest;
use App\Modules\Deduplication\Presentation\Http\Requests\RejectDuplicateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DuplicateCandidateController
{
    public function __construct(private readonly DuplicatesPresenter $presenter) {}

    public function index(DuplicateIndexRequest $request, BrowseDuplicateCandidates $browse): Response|RedirectResponse
    {
        $cursor = $request->cursor();

        try {
            $page = $browse($cursor, $request->pageSize());
        } catch (DeduplicationRejected $rejected) {
            return redirect()->route('duplicates.index')->with('error', $rejected->getMessage());
        }

        return Inertia::render('Duplicates/Index', $this->presenter->index($page, $cursor !== null, $request->pageSize()));
    }

    public function show(Request $request, InspectDuplicateCandidate $inspect, string $candidate): Response
    {
        try {
            $comparison = $inspect($candidate, (string) $request->user()?->getKey());
        } catch (CandidateNotFound) {
            abort(404);
        }

        return Inertia::render('Duplicates/Compare', $this->presenter->compare($comparison));
    }

    public function same(ConfirmDuplicateRequest $request, ConfirmDuplicateSame $confirm, string $candidate): RedirectResponse
    {
        try {
            $outcome = $confirm($candidate, $request->userId(), $request->reason());
        } catch (CandidateNotFound) {
            abort(404);
        } catch (DeduplicationRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return redirect()
            ->route('clusters.show', $outcome->survivorClusterId)
            ->with('success', $outcome->merged ? 'Vacancies merged. You can split a listing back out at any time.' : 'These vacancies were already merged.');
    }

    public function different(RejectDuplicateRequest $request, RejectDuplicatePair $reject, string $candidate): RedirectResponse
    {
        try {
            $reject($candidate, $request->userId(), $request->reason());
        } catch (CandidateNotFound) {
            abort(404);
        } catch (DeduplicationRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return redirect()
            ->route('duplicates.index')
            ->with('success', 'Marked as different vacancies. Automation will not merge this pair.');
    }

    public function skip(Request $request, SkipDuplicateCandidate $skip, string $candidate): RedirectResponse
    {
        try {
            $skip($candidate, (string) $request->user()?->getKey());
        } catch (CandidateNotFound) {
            abort(404);
        }

        return redirect()
            ->route('duplicates.index')
            ->with('success', 'Candidate skipped.');
    }
}
