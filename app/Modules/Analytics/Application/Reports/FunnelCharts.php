<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FunnelReader;
use App\Modules\Analytics\Application\Data\Chart;

/**
 * The personal funnel (docs/08, section 2): a report of the user's own search,
 * not a probability of anything.
 */
final readonly class FunnelCharts
{
    public function __construct(private FunnelReader $funnel) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $start = $context->calendar->start($context->filters->from)->format(DATE_ATOM);
        $end = $context->calendar->end($context->filters->to)->format(DATE_ATOM);
        $presets = $this->funnel->presets($context->userId, $start, $end);
        $vacancies = array_sum(array_column($presets, 'vacancies'));
        $scope = "Vacancies first seen {$context->filters->from} to {$context->filters->to}, under each preset's active version. Source, role, seniority, work mode and count basis do not apply.";

        return [
            new Chart(
                'funnel',
                'Funnel by preset',
                [
                    ['key' => 'preset', 'label' => 'Preset'],
                    ['key' => 'listings', 'label' => 'Listings observed'],
                    ['key' => 'vacancies', 'label' => 'Vacancies'],
                    ['key' => 'eligible', 'label' => 'Eligible'],
                    ['key' => 'above_alert', 'label' => 'Above alert score'],
                    ['key' => 'seen', 'label' => 'Seen'],
                    ['key' => 'saved', 'label' => 'Saved'],
                    ['key' => 'applied', 'label' => 'Applied'],
                    ['key' => 'interviewing', 'label' => 'Interviewing'],
                    ['key' => 'offers', 'label' => 'Offers'],
                    ['key' => 'dismissed', 'label' => 'Dismissed'],
                    ['key' => 'median_hours_to_action', 'label' => 'Median hours to first action'],
                ],
                $presets,
                $vacancies,
                'vacancies, counted once per preset',
                notes: [
                    ...($presets === [] ? ['No preset is active, so there is no funnel yet.'] : []),
                    $scope,
                    'A record of what you did, not a probability of being hired.',
                ],
            ),
            $this->reasons('dismissals', 'Why you dismissed vacancies', 'Your reason', $this->funnel->dismissalReasons($context->userId, $start, $end), static fn (string $reason): string => $reason),
            $this->reasons('exclusions', 'Why vacancies were not eligible', 'Rule', $this->funnel->exclusionReasons($context->userId, $start, $end), static fn (string $code): string => ucfirst(strtolower(str_replace('_', ' ', $code)))),
        ];
    }

    /**
     * @param  array<string, int>  $reasons
     * @param  callable(string): string  $label
     */
    private function reasons(string $id, string $title, string $heading, array $reasons, callable $label): Chart
    {
        $rows = [];

        foreach ($reasons as $reason => $count) {
            $rows[] = ['reason' => $label((string) $reason), 'vacancies' => $count];
        }

        return new Chart(
            $id,
            $title,
            [['key' => 'reason', 'label' => $heading], ['key' => 'vacancies', 'label' => 'Vacancies']],
            $rows,
            array_sum($reasons),
            'reasons',
        );
    }
}
