import { Link, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import DataTable from '@/components/DataTable';
import LocalTime from '@/components/LocalTime';
import ReasonLine from '@/components/ReasonLine';
import StatCard from '@/components/StatCard';
import { Alert, AlertDescription } from '@/components/ui/alert';
import type { PresetPreviewResult, PreviewSampleItem } from '@/contracts/pages';

function Sample({ sample }: { sample: PreviewSampleItem }) {
    const isAdmin = usePage().props.auth.user?.isAdmin === true;

    return (
        <li className="rounded-xl border border-border bg-card shadow-xs">
            <details>
                <summary className="flex w-full cursor-pointer flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3 text-sm">
                    <span className="inline-block min-w-10 font-semibold tabular-nums text-primary">
                        <span className="sr-only">Score </span>
                        {sample.score}
                    </span>
                    <span className="font-medium text-foreground">{sample.title}</span>
                    {sample.employerName !== null && <span className="text-foreground-secondary">{sample.employerName}</span>}
                    <span className="font-mono text-xs text-muted-foreground">{sample.sourceCode}</span>
                </summary>
                <div className="flex flex-col gap-3 border-t border-border-subtle px-4 py-3.5">
                    <ul className="flex flex-col gap-2">
                        {sample.reasons.map((reason, index) => (
                            <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                        ))}
                    </ul>
                    <p className="text-xs leading-5 text-muted-foreground">
                        First seen <LocalTime value={sample.firstSeenAt} />.{' '}
                        {isAdmin && (
                            <Link href={sample.listingUrl} className="link">
                                Open the listing
                            </Link>
                        )}
                    </p>
                </div>
            </details>
        </li>
    );
}

function SampleList({ title, hint, samples }: { title: string; hint: string; samples: PreviewSampleItem[] }) {
    return (
        <section aria-label={title} className="flex flex-col gap-2.5">
            <div className="flex flex-col gap-0.5">
                <h4 className="text-sm font-semibold text-foreground">{title}</h4>
                <p className="text-xs leading-5 text-muted-foreground">{hint}</p>
            </div>
            {samples.length === 0 ? (
                <p className="text-sm text-muted-foreground">None.</p>
            ) : (
                <ul className="flex flex-col gap-2.5">
                    {samples.map((sample) => (
                        <Sample key={sample.listingId} sample={sample} />
                    ))}
                </ul>
            )}
        </section>
    );
}

type PresetPreviewPanelProps = {
    result: PresetPreviewResult;
};

/**
 * What a configuration would do to the stored listings. Nothing here has been saved or activated; every number and
 * warning comes from the server.
 */
export default function PresetPreviewPanel({ result }: PresetPreviewPanelProps) {
    const share = result.evaluatedCount === 0 ? 0 : Math.round((result.eligibleCount * 100) / result.evaluatedCount);

    return (
        <section aria-label="Preview result" className="flex flex-col gap-5 rounded-xl border border-border-subtle bg-surface-subtle p-5">
            <header className="flex flex-col gap-1">
                <h3 className="text-base font-semibold text-foreground">Preview</h3>
                <p className="text-xs leading-5 text-muted-foreground">
                    Evaluated <LocalTime value={result.evaluatedAt} /> against the stored listings. Nothing was saved, activated or
                    sent.
                </p>
            </header>

            {result.warnings.length > 0 && (
                <div className="flex flex-col gap-2">
                    {result.warnings.map((warning) => (
                        <Alert key={warning} role="status" variant="warning">
                            <TriangleAlert aria-hidden="true" />
                            <AlertDescription>
                                <span className="font-semibold text-foreground">Warning: </span>
                                {warning}
                            </AlertDescription>
                        </Alert>
                    ))}
                </div>
            )}

            <dl className="grid grid-cols-2 gap-4 md:grid-cols-4">
                <StatCard label="Listings evaluated" value={result.evaluatedCount} tone="muted" />
                <StatCard
                    label="Selected"
                    value={result.eligibleCount}
                    tone="success"
                    hint={`${share}% · score at least ${result.eligibilityThreshold}`}
                />
                <StatCard label="Excluded" value={result.excludedCount} tone="muted" />
                <StatCard
                    label="Would alert"
                    value={result.alertEligibleCount}
                    tone="info"
                    hint={`${result.alertsLastSevenDays} first seen in the last 7 days · score at least ${result.notificationThreshold}`}
                />
            </dl>

            {result.exclusions.length > 0 && (
                <section aria-label="Why listings were excluded" className="flex flex-col gap-2">
                    <h4 className="text-sm font-semibold text-foreground">Most common reasons for exclusion</h4>
                    <DataTable embedded density="compact" label="Exclusion reasons table, scrollable" className="max-w-xl">
                        <thead>
                            <tr>
                                <th scope="col">Reason</th>
                                <th scope="col" className="text-right">
                                    Listings
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.exclusions.map((exclusion) => (
                                <tr key={exclusion.code}>
                                    <td>{exclusion.label}</td>
                                    <td className="text-right font-semibold tabular-nums text-foreground">{exclusion.count}</td>
                                </tr>
                            ))}
                        </tbody>
                    </DataTable>
                    <p className="text-xs leading-5 text-muted-foreground">A listing that fails several rules is counted under each.</p>
                </section>
            )}

            <div className="grid gap-5 lg:grid-cols-2">
                <SampleList title="Best selected listings" hint="Highest scores first." samples={result.included} />
                <SampleList
                    title="Closest excluded listings"
                    hint="Highest scores among those excluded. Open one to see which rule excluded it."
                    samples={result.excluded}
                />
            </div>
        </section>
    );
}
