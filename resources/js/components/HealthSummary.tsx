import type { HealthCounts, SourceHealthState } from '@/contracts/pages';
import { HealthBadge } from '@/components/StatusBadges';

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

/**
 * How many sources are in each health state. The numbers come from the same server query as the sources page.
 */
export default function HealthSummary({ counts }: HealthSummaryProps) {
    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
            {order.map(({ state, key }) => (
                <div key={state} className="rounded-lg border border-slate-200 bg-white p-4">
                    <dt className="text-sm">
                        <HealthBadge state={state} />
                    </dt>
                    <dd className="mt-2 text-2xl font-semibold">
                        {counts[key]}
                        <span className="sr-only"> of {counts.total} sources</span>
                    </dd>
                </div>
            ))}
        </dl>
    );
}
