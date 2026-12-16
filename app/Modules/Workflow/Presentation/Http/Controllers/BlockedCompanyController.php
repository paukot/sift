<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\BlockEmployer;
use App\Modules\Workflow\Application\BrowseBlockedEmployers;
use App\Modules\Workflow\Application\Data\BlockedEmployer;
use App\Modules\Workflow\Application\UnblockEmployer;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\BlockCompanyRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BlockedCompanyController
{
    public function index(WorkflowRequest $request, BrowseBlockedEmployers $browse): Response
    {
        $view = $browse($request->userId(), $request->string('q')->limit(200, '')->toString());

        return Inertia::render('Settings/BlockedCompanies', [
            'companies' => array_map(static fn (BlockedEmployer $block): array => [
                'id' => $block->id,
                'name' => $block->displayName,
                'reason' => $block->reason,
                'blockedAt' => $block->blockedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
                'unblockUrl' => route('settings.blocked-companies.destroy', $block->id, absolute: false),
            ], $view->blocks),
            'suggestions' => $view->suggestions,
            'settingsUrl' => route($request->user()?->can('operate-sources') === true ? 'settings.index' : 'account.show', absolute: false),
        ]);
    }

    public function store(BlockCompanyRequest $request, BlockEmployer $block): RedirectResponse
    {
        try {
            $blocked = $block($request->tenantId(), $request->userId(), $request->employerId(), $request->companyName(), $request->reason());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', "{$blocked->displayName} is now blocked: it is hidden and sends no alerts.");
    }

    public function destroy(WorkflowRequest $request, UnblockEmployer $unblock, string $block): RedirectResponse
    {
        try {
            $name = $unblock($request->userId(), $block);
        } catch (WorkflowItemNotFound) {
            abort(404);
        }

        return back()->with('success', "{$name} is no longer blocked.");
    }
}
