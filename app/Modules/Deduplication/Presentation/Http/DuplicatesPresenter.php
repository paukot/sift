<?php

namespace App\Modules\Deduplication\Presentation\Http;

use App\Modules\Deduplication\Application\BrowseDuplicateCandidates;
use App\Modules\Deduplication\Application\Data\CandidateComparisonView;
use App\Modules\Deduplication\Application\Data\CandidateQueueItemView;
use App\Modules\Deduplication\Application\Data\CandidateQueuePageView;
use App\Modules\Deduplication\Application\Data\CandidateSideView;
use App\Shared\Presentation\DisplayText;
use App\Shared\Presentation\PageSize;
use App\Shared\Presentation\Pagination;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Formats deduplication review queue and side-by-side comparison props for
 * Inertia pages. Plain strings only, never raw source HTML.
 */
final class DuplicatesPresenter
{
    /**
     * @var array<string, string>
     */
    private const SIGNAL_LABELS = [
        'employer_identity' => 'Employer identity',
        'title_role' => 'Title and role',
        'description_fingerprint' => 'Description fingerprint',
        'location_work_mode' => 'Location and work mode',
        'salary_contract' => 'Salary and contract',
        'publication_proximity' => 'Publication proximity',
    ];

    /**
     * @return array<string, mixed>
     */
    public function index(CandidateQueuePageView $page, bool $hasCursor, int $perPage = BrowseDuplicateCandidates::DEFAULT_LIMIT): array
    {
        $urlFor = Pagination::urls('duplicates.index', [PageSize::PARAMETER => $perPage]);

        return [
            'openCount' => $page->openCount,
            'items' => array_map($this->queueItem(...), $page->items),
            'pagination' => Pagination::cursor(
                $perPage,
                count($page->items),
                $hasCursor ? $urlFor(['cursor' => null]) : null,
                null,
                $page->nextCursor === null ? null : $urlFor(['cursor' => $page->nextCursor]),
                $urlFor,
            ),
            'urls' => [
                'index' => route('duplicates.index', absolute: false),
                'feed' => route('feed.index', absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function compare(CandidateComparisonView $view): array
    {
        return [
            'candidate' => [
                'id' => $view->id,
                'score' => $view->score,
                'proposedDecision' => $view->proposedDecision,
                'ruleVersion' => $view->ruleVersion,
                'matchKind' => $view->matchKind,
                'userDecision' => $view->userDecision,
                'agencyCapped' => $view->agencyCapped,
                'employerCompatibility' => $view->employerCompatibility,
                'employerCompatible' => $view->employerCompatible,
                'canMerge' => $view->canMerge,
                'staleReason' => $view->staleReason,
                'createdAt' => $this->time($view->createdAt),
            ],
            'left' => $this->side($view->left),
            'right' => $this->side($view->right),
            'signals' => array_map(fn (array $signal): array => [
                'code' => $signal['code'],
                'label' => self::SIGNAL_LABELS[$signal['code']] ?? $signal['code'],
                'score' => $signal['score'],
                'maxScore' => $signal['maxScore'],
                'unknown' => $signal['unknown'],
                'status' => $signal['status'],
                'summary' => $this->signalSummary($signal),
            ], $view->signals),
            'workflowPreview' => [
                'survivorSide' => $view->workflowPreview->survivorSide,
                'survivorClusterId' => $view->workflowPreview->survivorClusterId,
                'absorbedClusterId' => $view->workflowPreview->absorbedClusterId,
                'resultingStatus' => $view->workflowPreview->resultingStatus,
                'combinedNoteCount' => $view->workflowPreview->combinedNoteCount,
                'combinedTagCount' => $view->workflowPreview->combinedTagCount,
                'tagCapExceeded' => $view->workflowPreview->tagCapExceeded,
                'earliestFollowUpOn' => $view->workflowPreview->earliestFollowUpOn,
                'summary' => $view->workflowPreview->summary,
            ],
            'urls' => [
                'index' => route('duplicates.index', absolute: false),
                'same' => route('duplicates.same', $view->id, absolute: false),
                'different' => route('duplicates.different', $view->id, absolute: false),
                'skip' => route('duplicates.skip', $view->id, absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queueItem(CandidateQueueItemView $item): array
    {
        return [
            'id' => $item->id,
            'score' => $item->score,
            'ruleVersion' => $item->ruleVersion,
            'agencyCapped' => $item->agencyCapped,
            'employerCompatibility' => $item->employerCompatibility,
            'createdAt' => $this->time($item->createdAt),
            'left' => $this->side($item->left),
            'right' => $this->side($item->right),
            'urls' => [
                'compare' => route('duplicates.show', $item->id, absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function side(CandidateSideView $side): array
    {
        $externalUrl = $side->canonicalUrl === '' ? null : DisplayText::safeUrl($side->canonicalUrl);

        return [
            'listingId' => $side->listingId,
            'clusterId' => $side->clusterId,
            'title' => $side->title,
            'employerName' => $side->employerName,
            'employerIsAgency' => $side->employerIsAgency,
            'sourceCode' => $side->sourceCode,
            'sourceName' => $side->showSourceName ? $side->sourceName : 'Original listing',
            'externalUrl' => $side->isLive ? $externalUrl : null,
            'lifecycleStatus' => $side->lifecycleStatus,
            'isLive' => $side->isLive,
            'workMode' => $side->workMode,
            'locations' => DisplayText::locations($side->locations),
            'salaries' => $side->salaries,
            'publishedAt' => $this->time($side->publishedAt),
            'firstSeenAt' => $this->time($side->firstSeenAt),
            'workflowStatus' => $side->workflowStatus,
            'noteCount' => $side->noteCount,
            'tagCount' => $side->tagCount,
            'followUpOn' => $side->followUpOn,
            'urls' => [
                'listing' => route('listings.show', $side->listingId, absolute: false),
                'cluster' => $side->clusterId === null ? null : route('clusters.show', $side->clusterId, absolute: false),
            ],
        ];
    }

    /**
     * @param  array{code: string, score: int, maxScore: int, unknown: bool, status: string, detail: array<string, mixed>}  $signal
     */
    private function signalSummary(array $signal): string
    {
        if ($signal['unknown']) {
            return 'Missing evidence — earns 0 points';
        }

        $detail = $signal['detail'];

        return match ($signal['code']) {
            'employer_identity' => match ($detail['matchKind'] ?? null) {
                'same_employer_id', 'same_normalized_name' => 'Same normalized employer',
                'same_match_name' => 'Same employer, different legal form',
                'alias_match' => 'Matched via employer alias',
                'different_employers' => 'Different employers (blocks automatic merge)',
                default => $signal['status'],
            },
            'title_role' => match ($detail['matchKind'] ?? null) {
                'exact_normalized_title' => 'Exact normalized title match',
                default => sprintf(
                    'Token overlap %d/15%s%s',
                    is_int($detail['tokenScore'] ?? null) ? $detail['tokenScore'] : 0,
                    ($detail['roleMatched'] ?? false) === true ? ', same role' : '',
                    ($detail['seniorityMatched'] ?? false) === true ? ', same seniority' : '',
                ),
            },
            'description_fingerprint' => ($detail['reason'] ?? null) === 'exact_fingerprint_match'
                ? 'Exact description fingerprint match'
                : 'Description fingerprints differ',
            'location_work_mode' => match ($detail['matchKind'] ?? ($detail['conflict'] ?? null)) {
                'remote_vs_onsite' => 'Work-mode conflict (remote vs on-site)',
                'shared_city' => 'Shared normalized city',
                'both_remote' => 'Both remote',
                'different_cities' => 'Different cities',
                'compatible_work_mode' => 'Compatible work modes',
                default => $signal['status'],
            },
            'salary_contract' => match ($signal['status']) {
                'matched' => 'Overlapping salary ranges in matching context',
                'partial' => 'Within 15% in matching salary context',
                default => 'Salary ranges do not overlap',
            },
            'publication_proximity' => is_int($detail['diffDays'] ?? null)
                ? sprintf('Published %d day(s) apart', $detail['diffDays'])
                : $signal['status'],
            default => $signal['status'],
        };
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
