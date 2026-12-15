import { Link } from '@inertiajs/react';
import LocalTime from '@/components/LocalTime';
import type { PresetPreviewResult, PreviewReason, PreviewSampleItem, ReasonSeverity } from '@/contracts/pages';
import { focusRing } from '@/lib/ui';

const severityStyles: Record<ReasonSeverity, { label: string; symbol: string; classes: string }> = {
    hard_failure: { label: 'Excludes', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    penalty: { label: 'Lowers score', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    match: { label: 'Matches', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    note: { label: 'Note', symbol: '·', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

function Stat({ label, value, detail }: { label: string; value: number | string; detail?: string }) {
    return (
        <div className="rounded-md border border-slate-200 bg-white px-4 py-3">
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">{label}</dt>
            <dd className="mt-1 text-2xl font-semibold text-slate-900">{value}</dd>
            {detail !== undefined && <dd className="mt-0.5 text-xs text-slate-600">{detail}</dd>}
        </div>
    );
}

function ReasonLine({ reason }: { reason: PreviewReason }) {
    const style = severityStyles[reason.severity];

    return (
        <li className="flex flex-wrap items-baseline gap-2 text-xs">
            <span
                className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 font-medium ${style.classes}`}
            >
                <span aria-hidden="true">{style.symbol}</span>
                {style.label}
            </span>
            <span className="font-medium text-slate-900">{reason.label}</span>
            {reason.evidence.length > 0 && (
                <span className="text-slate-700">
                    {reason.evidence.map((entry) => `${entry.key}: ${entry.value}`).join(' · ')}
                </span>
            )}
        </li>
    );
}

function Sample({ sample }: { sample: PreviewSampleItem }) {
    return (
        <li className="rounded-md border border-slate-200 bg-white">
            <details>
                <summary className={`flex cursor-pointer flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3 ${focusRing}`}>
                    <span className="inline-block min-w-12 font-semibold text-slate-900">
                        <span className="sr-only">Score </span>
                        {sample.score}
                    </span>
                    <span className="font-medium text-slate-900">{sample.title}</span>
                    {sample.employerName !== null && <span className="text-sm text-slate-700">{sample.employerName}</span>}
                    <span className="text-xs text-slate-600">{sample.sourceCode}</span>
                </summary>
                <div className="border-t border-slate-200 px-4 py-3">
                    <ul className="flex flex-col gap-1.5">
                        {sample.reasons.map((reason, index) => (
                            <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                        ))}
                    </ul>
                    <p className="mt-3 text-xs text-slate-600">
                        First seen <LocalTime value={sample.firstSeenAt} />.{' '}
                        <Link href={sample.listingUrl} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                            Open the listing
                        </Link>
                    </p>
                </div>
            </details>
        </li>
    );
}

function SampleList({ title, hint, samples }: { title: string; hint: string; samples: PreviewSampleItem[] }) {
    return (
        <section aria-label={title}>
            <h4 className="text-sm font-semibold text-slate-900">{title}</h4>
            <p className="mt-0.5 text-xs text-slate-600">{hint}</p>
            {samples.length === 0 ? (
                <p className="mt-2 text-sm text-slate-600">None.</p>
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
        <section aria-label="Preview result" className="flex flex-col gap-5 rounded-lg border border-slate-300 bg-slate-50 p-4">
            <header>
                <h3 className="text-base font-semibold text-slate-900">Preview</h3>
                <p className="text-xs text-slate-600">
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
                            className="rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900"
                        >
                            <span aria-hidden="true">! </span>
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
                    <h4 className="text-sm font-semibold text-slate-900">Most common reasons for exclusion</h4>
                    <table className="mt-2 w-full max-w-xl text-left text-sm">
                        <thead className="text-xs uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" className="py-1 pr-4 font-medium">
                                    Reason
                                </th>
                                <th scope="col" className="py-1 text-right font-medium">
                                    Listings
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
                            {result.exclusions.map((exclusion) => (
                                <tr key={exclusion.code}>
                                    <td className="py-1.5 pr-4">{exclusion.label}</td>
                                    <td className="py-1.5 text-right font-medium">{exclusion.count}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <p className="mt-1 text-xs text-slate-600">A listing that fails several rules is counted under each.</p>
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
