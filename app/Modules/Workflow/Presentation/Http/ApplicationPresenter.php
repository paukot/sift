<?php

namespace App\Modules\Workflow\Presentation\Http;

use App\Modules\Workflow\Application\Data\ApplicationPage;
use App\Modules\Workflow\Application\Data\ApplicationQuery;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\CvResult;
use App\Modules\Workflow\Application\Data\LookalikeVacancy;
use App\Modules\Workflow\Application\Data\VacancyCandidate;
use App\Shared\Clock\Clock;
use App\Shared\Presentation\DisplayText;
use App\Shared\Presentation\PageSize;
use App\Shared\Presentation\Pagination;

/**
 * The applications page props. Dates are Y-m-d, and a typed link is offered
 * only when it is http or https.
 */
final readonly class ApplicationPresenter
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  list<VacancyCandidate>  $candidates
     * @param  int|null  $followUpDays  how long after applying the form proposes a follow-up, or null for none
     * @param  list<CvResult>  $cvResults
     * @return array<string, mixed>
     */
    public function index(ApplicationPage $page, ApplicationQuery $query, ?LookalikeVacancy $lookalike, array $candidates, ?int $followUpDays, array $cvResults): array
    {
        return [
            'filters' => ['stage' => $query->stage ?? '', 'kind' => $query->kind ?? ''],
            'sort' => ['key' => $query->sort, 'direction' => $query->direction],
            'stages' => array_map(static fn (string $stage): array => ['value' => $stage, 'label' => ucfirst($stage)], ApplicationRow::STAGES),
            'rows' => array_map($this->row(...), $page->rows),
            'pagination' => Pagination::numbered(
                $page->page,
                $page->perPage,
                $page->total,
                count($page->rows),
                Pagination::urls('applications.index', array_filter([
                    'stage' => $query->stage,
                    'kind' => $query->kind,
                    'sort' => $query->sort,
                    'dir' => $query->direction,
                    PageSize::PARAMETER => $page->perPage,
                ])),
            ),
            'lookalike' => $lookalike === null ? null : [
                'title' => $lookalike->title,
                'company' => $lookalike->company,
                'url' => route('clusters.show', $lookalike->clusterId, absolute: false),
            ],
            'candidates' => array_map(static fn (VacancyCandidate $candidate): array => $candidate->toArray(), $candidates),
            'followUpDays' => $followUpDays,
            'cvResults' => array_map(static fn (CvResult $result): array => [
                'id' => $result->cvId,
                'name' => $result->name,
                'sent' => $result->sent,
                'replies' => $result->replies,
                'interviews' => $result->interviews,
            ], $cvResults),
            'today' => $this->clock->now()->format('Y-m-d'),
            'urls' => [
                'index' => route('applications.index', absolute: false),
                'store' => route('applications.store', absolute: false),
                'track' => route('applications.track', absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ApplicationRow $row): array
    {
        $manual = $row->kind === ApplicationRow::MANUAL;
        $overdue = $row->followUpOn !== null
            && $row->followUpOn < $this->clock->now()->format('Y-m-d')
            && in_array($row->stage, ApplicationRow::LIVE_STAGES, true);

        return [
            'kind' => $row->kind,
            'id' => $row->id,
            'title' => $row->title,
            'company' => $row->company,
            'externalUrl' => $row->url === null ? null : DisplayText::safeUrl($row->url),
            'appliedOn' => $row->appliedOn,
            'stage' => $row->stage,
            'followUpOn' => $row->followUpOn,
            'followUpOverdue' => $overdue,
            'nextAction' => $row->nextAction,
            'channel' => $row->channel,
            'note' => $row->note,
            'moves' => $row->moves,
            'quietDays' => $row->quietDays,
            'cv' => $row->cvId === null ? null : ['id' => $row->cvId, 'name' => $row->cvName],
            'urls' => [
                'show' => $manual ? null : route('clusters.show', $row->id, absolute: false),
                'stage' => $manual ? route('applications.stage', $row->id, absolute: false) : route('workflow.status', $row->id, absolute: false),
                'update' => $manual ? route('applications.update', $row->id, absolute: false) : null,
                'destroy' => $manual ? route('applications.destroy', $row->id, absolute: false) : null,
                'followUp' => $manual ? null : route('workflow.follow-up', $row->id, absolute: false),
                'cv' => $manual ? null : route('workflow.cv', $row->id, absolute: false),
                'notes' => $manual ? null : route('workflow.notes.store', $row->id, absolute: false),
            ],
        ];
    }
}
