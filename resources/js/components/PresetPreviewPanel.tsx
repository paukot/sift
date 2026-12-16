import { Link, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import LocalTime from '@/components/LocalTime';
import ReasonLine from '@/components/ReasonLine';
import type { PresetPreviewResult, PreviewSampleItem } from '@/contracts/pages';

function Stat({ label, value, detail }: { label: string; value: number | string; detail?: string }) {
    return (
        <div className="rounded-xl border bg-card px-4 py-3">
            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-2xl font-semibold text-foreground">{value}</dd>
            {detail !== undefined && <dd className="mt-0.5 text-xs text-muted-foreground">{detail}</dd>}
        </div>
    );
}

function Sample({ sample }: { sample: PreviewSampleItem }) {
    const isAdmin = usePage().props.auth.user?.isAdmin === true;

    return (
        <li className="rounded-xl border bg-card">
            <details>
                <summary className="flex cursor-pointer flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3">
                    <span className="inline-block min-w-12 font-semibold text-foreground">
                        <span className="sr-only">Score </span>
                        {sample.score}
                    </span>
                    <span className="font-medium text-foreground">{sample.title}</span>
                    {sample.employerName !== null && <span className="text-sm text-muted-foreground">{sample.employerName}</span>}
                    <span className="text-xs text-muted-foreground">{sample.sourceCode}</span>
                </summary>
                <div className="border-t border-border px-4 py-3">
                    <ul className="flex flex-col gap-1.5">
                        {sample.reasons.map((reason, index) => (
                            <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                        ))}
                    </ul>
                    <p className="mt-3 text-xs text-muted-foreground">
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
        <section aria-label={title}>
            <h4 className="text-sm font-semibold text-foreground">{title}</h4>
            <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>
            {samples.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">None.</p>
            ) : (
                <ul className="mt-2 flex flex-col gap-2">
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
        <section aria-label="Preview result" className="flex flex-col gap-5 rounded-lg border border-input bg-muted/40 p-4">
            <header>
                <h3 className="text-base font-semibold text-foreground">Preview</h3>
                <p className="text-xs text-muted-foreground">
                    Evaluated <LocalTime value={result.evaluatedAt} /> against the stored listings. Nothing was saved, activated or
                    sent.
                </p>
            </header>

            {result.warnings.length > 0 && (
                <div className="flex flex-col gap-2">
                    {result.warnings.map((warning) => (
                        <p
                            key={warning}
                            role="status"
                            className="rounded-md border border-warning/30 bg-warning/10 px-4 py-2 text-sm text-warning"
                        >
                            <TriangleAlert className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />
                            <span className="font-medium">Warning: </span>
                            {warning}
                        </p>
                    ))}
                </div>
            )}

            <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
                <Stat label="Listings evaluated" value={result.evaluatedCount} />
                <Stat
                    label="Selected"
                    value={result.eligibleCount}
                    detail={`${share}% · score at least ${result.eligibilityThreshold}`}
                />
                <Stat label="Excluded" value={result.excludedCount} />
                <Stat
                    label="Would alert"
                    value={result.alertEligibleCount}
                    detail={`${result.alertsLastSevenDays} first seen in the last 7 days · score at least ${result.notificationThreshold}`}
                />
            </dl>

            {result.exclusions.length > 0 && (
                <section aria-label="Why listings were excluded">
                    <h4 className="text-sm font-semibold text-foreground">Most common reasons for exclusion</h4>
                    <table className="data-table mt-2 max-w-xl text-left">
                        <thead>
                            <tr>
                                <th scope="col">Reason</th>
                                <th scope="col">Listings</th>
                            </tr>
                        </thead>
                        <tbody>
                            {result.exclusions.map((exclusion) => (
                                <tr key={exclusion.code}>
                                    <td className="py-1.5 pr-4">{exclusion.label}</td>
                                    <td className="py-1.5 text-right font-medium">{exclusion.count}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <p className="mt-1 text-xs text-muted-foreground">A listing that fails several rules is counted under each.</p>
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
