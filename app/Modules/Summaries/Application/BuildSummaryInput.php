<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\Data\SnapshotTermDetail;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Domain\InputSegment;
use App\Modules\Summaries\Domain\PersonalDataRedactor;
use App\Shared\Presentation\DisplayText;

/**
 * Builds the compact, labeled input of one listing (docs/07, section 3, steps
 * 3 and 4): only fields the source policy permits, contact details removed,
 * whole lines only up to the size limit. The same snapshot and policy always
 * give the same lines, which is what lets the page show the line a claim cites.
 *
 * Nothing about the user (notes, status, presets, scores) is ever included.
 */
final readonly class BuildSummaryInput
{
    private const MAX_LINE_LENGTH = 1000;

    public function __construct(private PersonalDataRedactor $redactor) {}

    public function __invoke(ListingDetail $listing, SourcePermissions $permissions, int $policyVersion, string $language): ?SummaryRequest
    {
        $snapshot = $listing->currentSnapshot;

        if ($snapshot === null || $snapshot->description === null || ! $permissions->storeDescription) {
            return null;
        }

        /** @var array<string, list<string>> $facts */
        $facts = [];

        if ($permissions->allowsMetadata('title')) {
            $facts['title'] = [$snapshot->title];
        }

        if ($permissions->allowsMetadata('employer') && $listing->employer !== null) {
            $facts['employer'] = [$listing->employer->canonicalName];
        }

        if ($snapshot->seniorityName !== null) {
            $facts['seniority'] = [$snapshot->seniorityName];
        }

        if ($snapshot->workMode !== null) {
            $facts['work_mode'] = [trim($snapshot->workMode->value.' '.($snapshot->officeFrequency ?? ''))];
        }

        if ($permissions->allowsMetadata('location')) {
            $facts['location'] = DisplayText::locations($snapshot->locations);
        }

        $facts['language'] = $snapshot->languages;

        if ($permissions->allowsMetadata('salary')) {
            $facts['salary'] = array_map($this->salary(...), $snapshot->salaryRanges);
        }

        if ($permissions->allowsMetadata('technologies')) {
            foreach ($snapshot->termsByRelation['skill'] ?? [] as $term) {
                $facts[$this->skillGroup($term)][] = $term->displayName;
            }
        }

        $facts['paragraph'] = preg_split('/\R+/u', $snapshot->description) ?: [];

        $segments = [];
        $length = 0;
        $hasDescription = false;

        foreach ($facts as $label => $values) {
            $number = 0;

            foreach ($values as $value) {
                // Numbered before redaction, so removing a line does not renumber the rest.
                $number++;
                $text = mb_substr($this->redactor->redact($value), 0, self::MAX_LINE_LENGTH);

                if ($text === '') {
                    continue;
                }

                $segment = new InputSegment("{$label}:{$number}", $text);
                $length += mb_strlen($segment->line()) + 1;

                if ($length > SummaryRequest::MAX_TEXT_LENGTH) {
                    break 2;
                }

                $segments[] = $segment;
                $hasDescription = $hasDescription || $label === 'paragraph';
            }
        }

        return $hasDescription ? new SummaryRequest($segments, $language, sourcePolicyVersion: $policyVersion) : null;
    }

    private function skillGroup(SnapshotTermDetail $term): string
    {
        return match ($term->requirement) {
            TermRequirement::Required => 'skills.required',
            TermRequirement::Preferred, TermRequirement::Optional => 'skills.preferred',
            default => 'skills.other',
        };
    }

    private function salary(SalaryRangeSummary $range): string
    {
        $formatted = DisplayText::salary($range->amountMinMinor, $range->amountMaxMinor, $range->currency, $range->period->value, $range->taxBasis->value);

        return $range->contractLabel === null ? $formatted : "{$range->contractLabel}: {$formatted}";
    }
}
