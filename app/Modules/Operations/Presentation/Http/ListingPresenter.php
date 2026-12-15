<?php

namespace App\Modules\Operations\Presentation\Http;

use App\Modules\Operations\Application\Data\ChangeEventView;
use App\Modules\Operations\Application\Data\FilterOption;
use App\Modules\Operations\Application\Data\ListingDetailView;
use App\Modules\Operations\Application\Data\ListingRowView;
use App\Modules\Operations\Application\Data\ListingsBrowseResult;
use App\Modules\Operations\Application\Data\ObservationView;
use App\Modules\Operations\Application\Data\SalaryView;
use App\Modules\Operations\Application\Data\SnapshotHistoryView;
use App\Modules\Operations\Application\Data\SnapshotTermView;
use App\Modules\Operations\Application\Data\StatusEventView;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns listing read models into typed Inertia page props. Formats integer
 * minor-unit money without floats and sanitizes external URLs.
 */
final class ListingPresenter
{
    /**
     * @param  array{source: string, status: string, q: string, work_mode: string, seniority: string, has_salary: string}  $filters
     * @return array<string, mixed>
     */
    public function index(ListingsBrowseResult $result, array $filters): array
    {
        $queryFilters = array_filter($filters, static fn (string $value): bool => $value !== '');

        return [
            'filters' => $filters,
            'listings' => [
                'items' => array_map($this->row(...), $result->items),
                'page' => $result->page,
                'perPage' => $result->perPage,
                'previousUrl' => $result->page > 1 ? $this->indexUrl($queryFilters, $result->page - 1) : null,
                'nextUrl' => $result->hasMore ? $this->indexUrl($queryFilters, $result->page + 1) : null,
            ],
            'options' => [
                'sources' => array_map($this->option(...), $result->sources),
                'seniorities' => array_map($this->option(...), $result->seniorities),
                'statuses' => [
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'stale', 'label' => 'Stale'],
                    ['value' => 'removed', 'label' => 'Removed'],
                ],
                'workModes' => [
                    ['value' => 'remote', 'label' => 'Remote'],
                    ['value' => 'hybrid', 'label' => 'Hybrid'],
                    ['value' => 'onsite', 'label' => 'On-site'],
                ],
                'salaryPresence' => [
                    ['value' => '1', 'label' => 'Has published salary'],
                    ['value' => '0', 'label' => 'Salary not published'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(ListingDetailView $detail): array
    {
        $current = $detail->currentSnapshot;
        $termsByRelation = [];

        if ($current !== null) {
            foreach ($current->termsByRelation as $relation => $terms) {
                $termsByRelation[$relation] = array_map($this->term(...), $terms);
            }
        }

        return [
            'listing' => [
                'id' => $detail->id,
                'externalId' => $detail->externalId,
                'canonicalUrl' => $this->safeUrl($detail->canonicalUrl),
                'rawUrl' => $detail->canonicalUrl,
                'lifecycleStatus' => $detail->lifecycleStatus,
                'missingRunCount' => $detail->missingRunCount,
                'firstSeenAt' => $this->time($detail->firstSeenAt),
                'lastSeenAt' => $this->time($detail->lastSeenAt),
                'lastCheckedAt' => $this->time($detail->lastCheckedAt),
                'lastDetailFetchedAt' => $this->time($detail->lastDetailFetchedAt),
                'publishedAt' => $this->time($detail->publishedAt),
                'expiresAt' => $this->time($detail->expiresAt),
                'removedAt' => $this->time($detail->removedAt),
                'reactivatedAt' => $this->time($detail->reactivatedAt),
                'source' => [
                    'code' => $detail->source->code,
                    'name' => $detail->source->name,
                    'showSourceName' => $detail->source->showSourceName,
                    'linkBackRequired' => $detail->source->linkBackRequired,
                    'urls' => [
                        'show' => $detail->source->code !== 'unknown'
                            ? route('operations.sources.show', ['sourceCode' => $detail->source->code], false)
                            : route('operations.sources.index', [], false),
                        'listings' => route('listings.index', ['source' => $detail->source->code], false),
                    ],
                ],
                'employer' => $detail->employer === null ? null : [
                    'id' => $detail->employer->id,
                    'canonicalName' => $detail->employer->canonicalName,
                    'domain' => $detail->employer->domain,
                    'country' => $detail->employer->country,
                    'isAgency' => $detail->employer->isAgency,
                ],
                'currentSnapshot' => $current === null ? null : [
                    'id' => $current->id,
                    'snapshotNumber' => $current->snapshotNumber,
                    'observedAt' => $this->time($current->observedAt),
                    'validFrom' => $this->time($current->validFrom),
                    'validTo' => $this->time($current->validTo),
                    'title' => $current->title,
                    'normalizedTitle' => $current->normalizedTitle,
                    'description' => $current->description,
                    'roleName' => $current->roleName,
                    'seniorityName' => $current->seniorityName,
                    'workMode' => $current->workMode,
                    'officeFrequency' => $current->officeFrequency,
                    'locations' => $this->formatLocations($current->locations),
                    'languages' => $current->languages,
                    'warnings' => $current->warnings,
                    'adapterVersion' => $current->adapterVersion,
                    'parserVersion' => $current->parserVersion,
                    'normalizerVersion' => $current->normalizerVersion,
                    'dictionaryVersion' => $current->dictionaryVersion,
                    'hashVersion' => $current->hashVersion,
                    'policyVersion' => $current->policyVersion,
                    'contentHash' => $current->contentHash,
                    'shortContentHash' => $current->shortContentHash,
                    'salaryRanges' => array_map($this->salary(...), $current->salaryRanges),
                    'termsByRelation' => $termsByRelation,
                ],
                'snapshots' => array_map($this->snapshotHistory(...), $detail->snapshots),
                'observations' => array_map($this->observation(...), $detail->observations),
                'statusEvents' => array_map($this->statusEvent(...), $detail->statusEvents),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ListingRowView $row): array
    {
        return [
            'id' => $row->id,
            'sourceCode' => $row->sourceCode,
            'sourceName' => $row->sourceName,
            'showSourceName' => $row->showSourceName,
            'linkBackRequired' => $row->linkBackRequired,
            'externalId' => $row->externalId,
            'canonicalUrl' => $this->safeUrl($row->canonicalUrl),
            'lifecycleStatus' => $row->lifecycleStatus,
            'title' => $row->title ?? '(No snapshot yet)',
            'employerName' => $row->employerName,
            'workMode' => $row->workMode,
            'seniorityName' => $row->seniorityName ?? $row->seniorityCode,
            'locations' => $this->formatLocations($row->locations),
            'salaries' => array_map($this->salary(...), $row->salaryRanges),
            'snapshotCount' => $row->snapshotCount,
            'firstSeenAt' => $this->time($row->firstSeenAt),
            'lastSeenAt' => $this->time($row->lastSeenAt),
            'missingRunCount' => $row->missingRunCount,
            'urls' => [
                'show' => route('listings.show', ['listing' => $row->id], false),
                'source' => $row->sourceCode !== 'unknown'
                    ? route('operations.sources.show', ['sourceCode' => $row->sourceCode], false)
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function option(FilterOption $option): array
    {
        return [
            'value' => $option->value,
            'label' => $option->label,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salary(SalaryView $salary): array
    {
        return [
            'id' => $salary->id,
            'contractLabel' => $salary->contractLabel,
            'currency' => $salary->currency,
            'period' => $salary->period,
            'taxBasis' => $salary->taxBasis,
            'isExplicit' => $salary->isExplicit,
            'formatted' => $this->formatSalary($salary),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function term(SnapshotTermView $term): array
    {
        return [
            'termId' => $term->termId,
            'code' => $term->code,
            'displayName' => $term->displayName,
            'relation' => $term->relation,
            'requirement' => $term->requirement,
            'confidence' => $term->confidence,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotHistory(SnapshotHistoryView $snapshot): array
    {
        return [
            'id' => $snapshot->id,
            'snapshotNumber' => $snapshot->snapshotNumber,
            'observedAt' => $this->time($snapshot->observedAt),
            'validFrom' => $this->time($snapshot->validFrom),
            'validTo' => $this->time($snapshot->validTo),
            'adapterVersion' => $snapshot->adapterVersion,
            'parserVersion' => $snapshot->parserVersion,
            'normalizerVersion' => $snapshot->normalizerVersion,
            'dictionaryVersion' => $snapshot->dictionaryVersion,
            'hashVersion' => $snapshot->hashVersion,
            'policyVersion' => $snapshot->policyVersion,
            'shortContentHash' => $snapshot->shortContentHash,
            'title' => $snapshot->title,
            'isCurrent' => $snapshot->isCurrent,
            'changes' => array_map($this->change(...), $snapshot->changes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function change(ChangeEventView $change): array
    {
        return [
            'id' => $change->id,
            'fieldCode' => $change->fieldCode,
            'oldValue' => $this->formatValue($change->oldValue),
            'newValue' => $this->formatValue($change->newValue),
            'materiality' => $change->materiality,
            'detectedAt' => $this->time($change->detectedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function observation(ObservationView $observation): array
    {
        return [
            'id' => $observation->id,
            'runId' => $observation->runId,
            'kind' => $observation->kind,
            'result' => $observation->result,
            'httpStatus' => $observation->httpStatus,
            'availabilitySignal' => $observation->availabilitySignal,
            'snapshotId' => $observation->snapshotId,
            'shortContentHash' => $observation->shortContentHash,
            'observedAt' => $this->time($observation->observedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusEvent(StatusEventView $event): array
    {
        return [
            'id' => $event->id,
            'fromStatus' => $event->fromStatus,
            'toStatus' => $event->toStatus,
            'reasonCode' => $event->reasonCode,
            'runId' => $event->runId,
            'occurredAt' => $this->time($event->occurredAt),
        ];
    }

    private function formatSalary(SalaryView $salary): string
    {
        $range = match (true) {
            $salary->amountMinMinor !== null && $salary->amountMaxMinor !== null && $salary->amountMinMinor === $salary->amountMaxMinor => $this->formatMinorAmount($salary->amountMinMinor),
            $salary->amountMinMinor !== null && $salary->amountMaxMinor !== null => $this->formatMinorAmount($salary->amountMinMinor).'–'.$this->formatMinorAmount($salary->amountMaxMinor),
            $salary->amountMinMinor !== null => 'from '.$this->formatMinorAmount($salary->amountMinMinor),
            $salary->amountMaxMinor !== null => 'up to '.$this->formatMinorAmount($salary->amountMaxMinor),
            default => 'unpublished',
        };

        $period = match ($salary->period) {
            'unknown' => 'unknown period',
            default => $salary->period,
        };

        $basis = match ($salary->taxBasis) {
            'net_plus_vat' => 'net + VAT',
            'unspecified' => 'tax basis unspecified',
            default => $salary->taxBasis,
        };

        return "{$range} {$salary->currency} / {$period}, {$basis}";
    }

    private function formatMinorAmount(int $minor): string
    {
        $whole = intdiv($minor, 100);
        $cents = abs($minor % 100);
        $formattedWhole = number_format($whole, 0, '.', ' ');

        if ($cents === 0) {
            return $formattedWhole;
        }

        return $formattedWhole.'.'.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<array<string, mixed>>  $locations
     * @return list<string>
     */
    private function formatLocations(array $locations): array
    {
        $formatted = [];

        foreach ($locations as $location) {
            $city = isset($location['city']) && is_string($location['city']) ? trim($location['city']) : '';
            $country = isset($location['country']) && is_string($location['country']) ? trim($location['country']) : '';
            $region = isset($location['region']) && is_string($location['region']) ? trim($location['region']) : '';

            $parts = array_values(array_filter([$city, $region, $country], static fn (string $part): bool => $part !== ''));

            if ($parts !== []) {
                $formatted[] = implode(', ', $parts);
            }
        }

        return array_values(array_unique($formatted));
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            $text = (string) $value;

            return $text === '' ? '—' : $text;
        }

        if ($value === []) {
            return '—';
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? '—' : $encoded;
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function indexUrl(array $filters, int $page): string
    {
        $params = $filters;

        if ($page > 1) {
            $params['page'] = (string) $page;
        }

        return route('listings.index', $params, false);
    }

    private function safeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (! is_string($scheme) || ! in_array(strtolower($scheme), ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
