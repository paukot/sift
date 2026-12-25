<?php

namespace App\Modules\Matching\Presentation\Http;

use App\Modules\Matching\Application\Data\ClusterDetail;
use App\Modules\Matching\Application\Data\ClusterMemberView;
use App\Modules\Matching\Application\Data\CompanyApplication;
use App\Modules\Matching\Application\Data\CompanyVacancy;
use App\Modules\Matching\Application\Data\CompanyView;
use App\Modules\Matching\Application\Data\ListingEvaluationView;
use App\Modules\Matching\Application\Data\PresetExplanation;
use App\Modules\Matching\Application\Data\SalaryContextView;
use App\Shared\Clock\Clock;
use App\Shared\Presentation\DisplayText;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The cluster page props: one vacancy, its source links and what every preset
 * decided about it. Source text is passed through as plain strings, never HTML,
 * and an external link survives only when it is http or https.
 */
final class ClusterPresenter
{
    public function __construct(
        private readonly ReasonPresenter $reasons,
        private readonly Clock $clock,
    ) {}

    /**
     * @param  array<int|string, mixed>  $feedQuery  the feed's filters and page the vacancy was opened from
     * @return array<string, mixed>
     */
    public function show(ClusterDetail $detail, array $feedQuery = []): array
    {
        $representative = $detail->representative();
        $feed = $detail->feedItem;
        $employerId = $representative->employerId ?? $feed->employerId ?? null;
        $blockId = $employerId === null ? null : ($detail->blockIdsByEmployerId[$employerId] ?? null);

        return [
            'cluster' => [
                'id' => $detail->id,
                'title' => $representative->title ?? $feed->title ?? '(No title)',
                'employerName' => $representative->employerName ?? $feed->employerName ?? null,
                'employerId' => $employerId,
                'block' => $blockId === null ? null : ['unblockUrl' => route('settings.blocked-companies.destroy', $blockId, absolute: false)],
                'isClosed' => $detail->isClosed,
                'firstSeenAt' => $this->time($detail->firstSeenAt),
                'lastActiveAt' => $this->time($detail->lastActiveAt),
                'openUntil' => $detail->isClosed ? null : $this->time($detail->openUntil),
                'isExpired' => ! $detail->isClosed && $detail->openUntil !== null && $detail->openUntil <= $this->clock->now(),
            ],
            'skillFit' => $detail->skillFit === null ? null : [
                'presetName' => $detail->skillFit->presetName,
                'known' => $detail->skillFit->known,
                'missing' => $detail->skillFit->missing,
            ],
            'company' => $detail->company === null ? null : $this->company($detail->company, $feedQuery),
            'feed' => $feed === null ? null : [
                'score' => $feed->score,
                'presetId' => $feed->presetId,
                'presetName' => $feed->presetName,
                'workflowStatus' => $feed->workflowStatus,
                'bestEvaluationId' => $feed->bestEvaluationId,
            ],
            'members' => array_map(fn (ClusterMemberView $member): array => $this->member($member) + [
                'ai' => $this->ai($member->listingId, $detail->summaries[$member->listingId] ?? null),
            ], $detail->members),
            'explanations' => array_map($this->explanation(...), $detail->explanations),
            'workflow' => array_diff_key($detail->workflow, ['keptAd' => true]),
            'keptAd' => isset($detail->workflow['keptAd']) ? $this->keptAd($detail->workflow['keptAd']) : null,
            'urls' => [
                'show' => $this->showUrl($detail->id, $feedQuery),
                'feed' => route('feed.index', $feedQuery, absolute: false),
                'split' => route('clusters.split', $detail->id, absolute: false),
                'status' => route('workflow.status', $detail->id, absolute: false),
                'restore' => route('workflow.restore', $detail->id, absolute: false),
                'followUp' => route('workflow.follow-up', $detail->id, absolute: false),
                'cv' => route('workflow.cv', $detail->id, absolute: false),
                'notes' => route('workflow.notes.store', $detail->id, absolute: false),
                'tags' => route('workflow.tags.store', $detail->id, absolute: false),
            ],
        ];
    }

    /**
     * The same vacancy for the feed's reading pane, without the rule by rule
     * explanation and the kept ad, which only the vacancy's own page shows.
     *
     * @param  array<int|string, mixed>  $feedQuery
     * @return array<string, mixed>
     */
    public function reading(ClusterDetail $detail, array $feedQuery): array
    {
        return array_diff_key($this->show($detail, $feedQuery), ['explanations' => true, 'keptAd' => true]);
    }

    /**
     * The user's own copy of the ad they applied to.
     *
     * @param  array<string, mixed>  $ad  as the workflow keeps it
     * @return array<string, mixed>
     */
    private function keptAd(array $ad): array
    {
        return [
            'sourceName' => $ad['sourceName'],
            'externalUrl' => DisplayText::safeUrl($ad['url']),
            'title' => $ad['title'],
            'company' => $ad['company'],
            'workMode' => $ad['workMode'],
            'locations' => DisplayText::locations($ad['locations']),
            'salaries' => array_map(fn (array $salary): array => $this->salary(new SalaryContextView(...$salary)), $ad['salaries']),
            'skills' => $ad['skills'],
            'description' => $ad['description'],
            'keptAt' => $ad['keptAt'],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $feedQuery
     * @return array<string, mixed>
     */
    private function company(CompanyView $company, array $feedQuery): array
    {
        return [
            'openCount' => $company->openCount,
            'openVacancies' => array_map(fn (CompanyVacancy $vacancy): array => [
                'title' => $vacancy->title,
                'cities' => array_map(DisplayText::city(...), $vacancy->cities),
                'postedAt' => $this->time($vacancy->postedAt),
                'score' => $vacancy->score,
                'url' => $this->showUrl($vacancy->clusterId, $feedQuery),
            ], $company->openVacancies),
            'timesPosted' => $company->history->timesPosted,
            'firstPostedAt' => $this->time($company->history->firstPostedAt),
            'applications' => array_map(fn (CompanyApplication $application): array => [
                'title' => $application->title,
                'on' => $application->appliedOn?->format('Y-m-d'),
                'status' => $application->status,
                'url' => $application->clusterId === null ? null : $this->showUrl($application->clusterId, $feedQuery),
            ], $company->applications),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $feedQuery
     */
    private function showUrl(string $clusterId, array $feedQuery): string
    {
        return route('clusters.show', ['cluster' => $clusterId, ...($feedQuery === [] ? [] : ['feed' => http_build_query($feedQuery)])], absolute: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function member(ClusterMemberView $member): array
    {
        $externalUrl = DisplayText::safeUrl($member->canonicalUrl);

        return [
            'listingId' => $member->listingId,
            'isRepresentative' => $member->isRepresentative,
            'isLive' => $member->isLive,
            'lifecycleStatus' => $member->lifecycleStatus,
            'sourceCode' => $member->sourceCode,
            'sourceName' => $member->showSourceName ? $member->sourceName : 'Original listing',
            'externalUrl' => $member->isLive ? $externalUrl : null,
            'title' => $member->title,
            'employerName' => $member->employerName,
            'employerIsAgency' => $member->employerIsAgency,
            'roleName' => $member->roleName,
            'seniorityName' => $member->seniorityName,
            'workMode' => $member->workMode,
            'officeFrequency' => $member->officeFrequency,
            'locations' => DisplayText::locations($member->locations),
            'languages' => $member->languages,
            'publishedAt' => $this->time($member->publishedAt),
            'firstSeenAt' => $this->time($member->firstSeenAt),
            'lastSeenAt' => $this->time($member->lastSeenAt),
            'snapshotNumber' => $member->snapshotNumber,
            'snapshotCount' => $member->snapshotCount,
            'description' => $member->description,
            'salaries' => array_map($this->salary(...), $member->salaries),
            'skills' => array_map(static fn ($skill): array => ['name' => $skill->name, 'requirement' => $skill->requirement], $member->skills),
            'decisionType' => $member->decisionType,
            'ruleVersion' => $member->ruleVersion,
            'similarityScore' => $member->similarityScore,
            'matchKind' => $member->matchKind,
            'urls' => ['listing' => route('listings.show', $member->listingId, absolute: false)],
        ];
    }

    /**
     * The AI panel of one listing, or null when there is nothing to show.
     *
     * @param  array<string, mixed>|null  $panel
     * @return array<string, mixed>|null
     */
    private function ai(string $listingId, ?array $panel): ?array
    {
        if ($panel === null) {
            return null;
        }

        return $panel + [
            'generateUrl' => in_array($panel['state'], ['available', 'failed'], true)
                ? route('summaries.generate', $listingId, absolute: false)
                : null,
        ];
    }

    /**
     * A salary with its context and every reason to doubt it.
     *
     * @return array<string, mixed>
     */
    private function salary(SalaryContextView $salary): array
    {
        $notes = [];

        if (! $salary->isExplicit) {
            $notes[] = 'Inferred by Sift from the listing, not stated as a figure by the source.';
        }

        if ($salary->taxBasis === 'unspecified') {
            $notes[] = 'The tax basis is not stated, so this cannot be compared with net or gross figures.';
        }

        if ($salary->period === 'unknown') {
            $notes[] = 'The pay period is not stated, so this cannot be compared with monthly or hourly figures.';
        }

        if ($salary->minMinor === null || $salary->maxMinor === null) {
            $notes[] = 'Only one end of the range is published.';
        }

        return [
            'contractLabel' => $salary->contractLabel,
            'formatted' => DisplayText::salary($salary->minMinor, $salary->maxMinor, $salary->currency, $salary->period, $salary->taxBasis),
            'isExplicit' => $salary->isExplicit,
            'notes' => $notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function explanation(PresetExplanation $explanation): array
    {
        $status = match (true) {
            $explanation->versionId === null => 'no_active_version',
            $explanation->evaluations === [] => 'not_evaluated',
            $explanation->isSelecting() => 'selected',
            default => 'excluded',
        };

        return [
            'presetId' => $explanation->presetId,
            'presetName' => $explanation->presetName,
            'priority' => $explanation->priority,
            'enabled' => $explanation->enabled,
            'versionNumber' => $explanation->versionNumber,
            'eligibilityThreshold' => $explanation->eligibilityThreshold,
            'notificationThreshold' => $explanation->notificationThreshold,
            'status' => $status,
            'evaluations' => array_map($this->evaluation(...), $explanation->evaluations),
            'urls' => ['preset' => route('presets.show', $explanation->presetId, absolute: false)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluation(ListingEvaluationView $view): array
    {
        $evaluation = $view->evaluation;
        $componentPoints = array_sum(array_map(static fn (array $component): int => $component['points'], $evaluation->components));
        $adjustmentPoints = array_sum(array_map(static fn (array $adjustment): int => (int) ($adjustment['points'] ?? 0), $evaluation->adjustments));

        return [
            'id' => $evaluation->id,
            'listingId' => $evaluation->listingId,
            'sourceName' => $view->sourceName,
            'isRepresentative' => $view->isRepresentative,
            'decidedFeed' => $view->decidedFeed,
            'eligible' => $evaluation->eligible,
            'score' => $evaluation->score,
            'evaluatedAt' => $this->time($evaluation->evaluatedAt),
            'matcherVersion' => $evaluation->matcherVersion,
            'rankingVersion' => $evaluation->rankingVersion,
            'dictionaryVersion' => $evaluation->dictionaryVersion,
            'components' => array_map(fn (array $component): array => [
                'component' => $component['component'],
                'label' => $this->reasons->label($component['component']),
                'points' => $component['points'],
                'maxPoints' => $component['maxPoints'],
            ], $evaluation->components),
            'adjustments' => array_map(fn (array $adjustment): array => [
                'code' => (string) ($adjustment['reason'] ?? ''),
                'label' => $this->reasons->label((string) ($adjustment['reason'] ?? '')),
                'points' => (int) ($adjustment['points'] ?? 0),
            ], $evaluation->adjustments),
            'componentPoints' => $componentPoints,
            'adjustmentPoints' => $adjustmentPoints,
            'reasons' => array_map($this->reasons->reason(...), $evaluation->reasons),
        ];
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
