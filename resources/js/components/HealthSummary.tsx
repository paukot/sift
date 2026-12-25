import StatCard, { StatGrid, type StatTone } from '@/components/StatCard';
import { healthIcon, healthLabel, healthTone } from '@/components/StatusBadges';
import type { HealthCounts, SourceHealthState } from '@/contracts/pages';
import { healthMeanings } from '@/lib/labels';

type HealthSummaryProps = {
    counts: HealthCounts;
};

const order: { state: SourceHealthState; key: keyof Omit<HealthCounts, 'total'> }[] = [
    { state: 'healthy', key: 'healthy' },
    { state: 'degraded', key: 'degraded' },
    { state: 'blocked', key: 'blocked' },
    { state: 'disabled', key: 'disabled' },
    { state: 'never_run', key: 'neverRun' },
];

const statTone = (state: SourceHealthState): StatTone => {
    const tone = healthTone(state);

    return tone === 'neutral' ? 'muted' : tone === 'primary' ? 'default' : tone;
};

/**
 * How many sources are in each health state, each with what the state means. The numbers come from the same server
 * query as the sources page.
 */
export default function HealthSummary({ counts }: HealthSummaryProps) {
    return (
        <StatGrid className="grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
            {order.map(({ state, key }) => (
                <StatCard
                    key={state}
                    label={healthLabel(state)}
                    value={counts[key]}
                    icon={healthIcon(state)}
                    tone={statTone(state)}
                    srSuffix={`of ${counts.total} sources`}
                    hint={healthMeanings[state].meaning}
                />
            ))}
        </StatGrid>
    );
}
