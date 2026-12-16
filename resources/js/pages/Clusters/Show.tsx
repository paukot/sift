import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import AiSummaryPanel from '@/components/AiSummaryPanel';
import LocalTime from '@/components/LocalTime';
import ReasonLine from '@/components/ReasonLine';
import { LifecycleBadge } from '@/components/StatusBadges';
import WorkflowPanel from '@/components/WorkflowPanel';
import type {
    ClusterMember,
    ClusterShowPageProps,
    ExplanationEvaluation,
    ExplanationStatus,
    PresetExplanationItem,
} from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

const statusBadges: Record<ExplanationStatus, { label: string; symbol: string; classes: string }> = {
    selected: { label: 'Selects this vacancy', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    excluded: { label: 'Does not select this vacancy', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    not_evaluated: { label: 'Not evaluated yet', symbol: '…', classes: 'border-sky-300 bg-sky-50 text-sky-900' },
    no_active_version: { label: 'No active version', symbol: '○', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="flex gap-2">
            <dt className="shrink-0 text-slate-600">{label}</dt>
            <dd className="min-w-0 text-slate-900">{children}</dd>
        </div>
    );
}

const decisionLabels: Record<string, string> = {
    exact: 'Exact listing',
    automatic: 'Auto-merged',
    suggested_confirmed: 'Confirmed merge',
    manual: 'Manual decision',
};

function MemberCard({ member, canSplit, onRequestSplit }: { member: ClusterMember; canSplit: boolean; onRequestSplit: (member: ClusterMember) => void }) {
    const present = (text: string | null, fallback = 'not stated') => text ?? fallback;

    return (
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                        {member.sourceName}
                        <LifecycleBadge status={member.lifecycleStatus} />
                        {member.isRepresentative && (
                            <span className="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-900">
                                Shown in the feed
                            </span>
                        )}
                    </h3>
                    {member.title !== null && <p className="mt-0.5 text-sm text-slate-700">{member.title}</p>}
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    {member.externalUrl !== null ? (
                        <a
                            href={member.externalUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={`font-medium text-indigo-700 underline ${focusRing}`}
                        >
                            Open the original listing<span className="sr-only"> on {member.sourceName} (opens in a new tab)</span>
                        </a>
                    ) : (
                        <span className="text-slate-600">{member.isLive ? 'No link available' : 'No longer listed by this source'}</span>
                    )}
                    <Link href={member.urls.listing} className={`text-indigo-700 underline ${focusRing}`}>
                        Snapshot history
                        <span className="sr-only"> of the listing on {member.sourceName}</span>
                    </Link>
                    {canSplit && (
                        <button type="button" onClick={() => onRequestSplit(member)} className={buttonSecondary}>
                            Split this listing out
                        </button>
                    )}
                </div>
            </div>

            <dl className="mt-3 grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <Fact label="Employer">
                    {present(member.employerName)}
                    {member.employerIsAgency === true && <span className="ml-1 text-slate-600">(agency)</span>}
                </Fact>
                <Fact label="Role">{present(member.roleName)}</Fact>
                <Fact label="Seniority">{present(member.seniorityName)}</Fact>
                <Fact label="Work mode">
                    {present(member.workMode)}
                    {member.officeFrequency !== null && <span className="text-slate-600"> · {member.officeFrequency}</span>}
                </Fact>
                <Fact label="Locations">{member.locations.length === 0 ? 'not stated' : member.locations.join('; ')}</Fact>
                <Fact label="Languages">{member.languages.length === 0 ? 'not stated' : member.languages.join(', ')}</Fact>
                <Fact label="Published">
                    <LocalTime value={member.publishedAt} empty="not stated" />
                </Fact>
                <Fact label="First seen">
                    <LocalTime value={member.firstSeenAt} />
                </Fact>
                <Fact label="Last seen">
                    <LocalTime value={member.lastSeenAt} />
                </Fact>
                <Fact label="Snapshot">
                    {member.snapshotNumber === null ? 'none yet' : `${member.snapshotNumber} of ${member.snapshotCount}`}
                </Fact>
                <Fact label="Membership">
                    {decisionLabels[member.decisionType] ?? member.decisionType}
                    {member.similarityScore !== null && <span className="text-slate-600"> · score {member.similarityScore}</span>}
                </Fact>
            </dl>

            <section aria-label={`Salary on ${member.sourceName}`} className="mt-4">
                <h4 className="text-sm font-semibold">Salary</h4>
                {member.salaries.length === 0 ? (
                    <p className="mt-1 text-sm text-slate-700">This source does not publish a salary for the listing.</p>
                ) : (
                    <ul className="mt-1 flex flex-col gap-2">
                        {member.salaries.map((salary, index) => (
                            <li key={`${salary.formatted}-${index}`} className="text-sm">
                                <span className="font-medium text-slate-900">
                                    {salary.contractLabel !== null ? `${salary.contractLabel}: ` : ''}
                                    {salary.formatted}
                                </span>
                                <span className="ml-2 text-xs text-slate-600">{salary.isExplicit ? 'stated by the source' : 'inferred'}</span>
                                {salary.notes.length > 0 && (
                                    <ul className="mt-0.5 list-disc pl-5 text-xs text-amber-900">
                                        {salary.notes.map((note) => (
                                            <li key={note}>{note}</li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {member.skills.length > 0 && (
                <section aria-label={`Skills on ${member.sourceName}`} className="mt-4">
                    <h4 className="text-sm font-semibold">Skills</h4>
                    <ul className="mt-1 flex flex-wrap gap-1.5">
                        {member.skills.map((skill) => (
                            <li key={`${skill.name}-${skill.requirement}`} className="rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-xs text-slate-800">
                                {skill.name} <span className="text-slate-600">· {skill.requirement}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {member.description !== null && member.description !== '' && (
                <details className="mt-4">
                    <summary className={`cursor-pointer text-sm font-medium text-indigo-700 ${focusRing}`}>Description from the source</summary>
                    <div className="mt-2 whitespace-pre-wrap break-words rounded-md bg-slate-50 p-3 text-sm text-slate-900">{member.description}</div>
                </details>
            )}

            {member.ai !== null && <AiSummaryPanel ai={member.ai} sourceName={member.sourceName} />}
        </li>
    );
}

function EvaluationBlock({ evaluation, preset }: { evaluation: ExplanationEvaluation; preset: PresetExplanationItem }) {
    return (
        <div className="rounded-md border border-slate-200 bg-slate-50 p-3">
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h5 className="text-sm font-semibold">
                    {evaluation.sourceName}
                    {evaluation.isRepresentative && <span className="font-normal text-slate-600"> (shown in the feed)</span>}
                </h5>
                <span className="text-sm">
                    Score <span className="font-semibold">{evaluation.score}</span>
                    {preset.eligibilityThreshold !== null && (
                        <span className="text-slate-600">
                            {' '}
                            · selected from {preset.eligibilityThreshold}
                            {preset.notificationThreshold !== null && `, alert from ${preset.notificationThreshold}`}
                        </span>
                    )}
                </span>
                <span className={`text-sm font-medium ${evaluation.eligible ? 'text-green-900' : 'text-red-900'}`}>
                    <span aria-hidden="true">{evaluation.eligible ? '✓ ' : '✕ '}</span>
                    {evaluation.eligible ? 'Eligible' : 'Excluded'}
                </span>
                {evaluation.decidedFeed && (
                    <span className="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-900">
                        Put this vacancy in your feed
                    </span>
                )}
            </div>

            <h6 className="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-700">Why</h6>
            <ul className="mt-1 flex flex-col gap-1.5">
                {evaluation.reasons.map((reason, index) => (
                    <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                ))}
            </ul>

            <h6 className="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-700">Score breakdown</h6>
            <table className="mt-1 w-full max-w-md text-left text-sm">
                <caption className="sr-only">
                    Points per component for {evaluation.sourceName} under {preset.presetName}
                </caption>
                <thead className="text-xs text-slate-600">
                    <tr>
                        <th scope="col" className="py-1 pr-4 font-medium">
                            Component
                        </th>
                        <th scope="col" className="py-1 text-right font-medium">
                            Points
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                    {evaluation.components.map((component) => (
                        <tr key={component.component}>
                            <th scope="row" className="py-1 pr-4 font-normal">
                                {component.label}
                            </th>
                            <td className="py-1 text-right">
                                {component.points} <span className="text-slate-600">/ {component.maxPoints}</span>
                            </td>
                        </tr>
                    ))}
                    {evaluation.adjustments.map((adjustment) => (
                        <tr key={adjustment.code}>
                            <th scope="row" className="py-1 pr-4 font-normal">
                                {adjustment.label}
                            </th>
                            <td className="py-1 text-right">{adjustment.points > 0 ? `+${adjustment.points}` : adjustment.points}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t border-slate-300">
                        <th scope="row" className="py-1 pr-4 text-left font-semibold">
                            Score
                        </th>
                        <td className="py-1 text-right font-semibold">{evaluation.score}</td>
                    </tr>
                </tfoot>
            </table>
            <p className="mt-1 text-xs text-slate-600">
                {evaluation.componentPoints} from components, {evaluation.adjustmentPoints >= 0 ? '+' : ''}
                {evaluation.adjustmentPoints} from adjustments, kept between 0 and 100.
            </p>

            <p className="mt-2 text-xs text-slate-600">
                Evaluated <LocalTime value={evaluation.evaluatedAt} /> · matcher {evaluation.matcherVersion} · ranking {evaluation.rankingVersion} · dictionary{' '}
                {evaluation.dictionaryVersion}
            </p>
        </div>
    );
}

function PresetSection({ explanation }: { explanation: PresetExplanationItem }) {
    const badge = statusBadges[explanation.status];

    return (
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold">
                    <Link href={explanation.urls.preset} className={`text-indigo-700 underline ${focusRing}`}>
                        {explanation.presetName}
                    </Link>
                    {explanation.versionNumber !== null && <span className="ml-2 text-sm font-normal text-slate-600">version {explanation.versionNumber}</span>}
                    {!explanation.enabled && <span className="ml-2 text-sm font-normal text-amber-900">disabled</span>}
                </h3>
                <span className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${badge.classes}`}>
                    <span aria-hidden="true">{badge.symbol}</span>
                    {badge.label}
                </span>
            </div>

            {explanation.status === 'no_active_version' && (
                <p className="mt-2 text-sm text-slate-700">This preset has no active version, so it has not looked at this vacancy.</p>
            )}
            {explanation.status === 'not_evaluated' && (
                <p className="mt-2 text-sm text-slate-700">
                    This version is active but has not evaluated this vacancy yet. The recalculation runs in the background; reload in a moment.
                </p>
            )}

            {explanation.evaluations.length > 0 && (
                <div className="mt-3 flex flex-col gap-3">
                    {explanation.evaluations.map((evaluation) => (
                        <EvaluationBlock key={evaluation.id} evaluation={evaluation} preset={explanation} />
                    ))}
                </div>
            )}
        </li>
    );
}

function SplitMemberDialog({
    member,
    splitUrl,
    onClose,
}: {
    member: ClusterMember | null;
    splitUrl: string;
    onClose: () => void;
}) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const reasonId = useId();
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        const dialog = dialogRef.current;

        if (dialog === null) {
            return;
        }

        if (member !== null && !dialog.open) {
            setReason('');
            dialog.showModal();
        }

        if (member === null && dialog.open) {
            dialog.close();
        }
    }, [member]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (member === null) {
            return;
        }

        router.post(
            splitUrl,
            { listing_id: member.listingId, reason, confirm: true },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => onClose(),
            },
        );
    };

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            onClose={onClose}
            className="m-auto w-full max-w-md rounded-lg border border-slate-300 bg-white p-6 shadow-xl backdrop:bg-slate-900/40"
        >
            <h2 id={titleId} className="text-lg font-semibold">
                Split this listing out?
            </h2>
            <p className="mt-2 text-sm text-slate-700">
                {member !== null
                    ? `${member.sourceName} (${member.title ?? 'listing'}) will become its own vacancy and be marked permanently different from the remaining listings so automation will not re-merge it. Your notes, tags and workflow status stay on this vacancy.`
                    : ''}
            </p>
            <form onSubmit={submit} className="mt-4 flex flex-col gap-4">
                <div>
                    <label htmlFor={reasonId} className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                        Reason
                    </label>
                    <input
                        id={reasonId}
                        type="text"
                        required
                        minLength={3}
                        maxLength={500}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        placeholder="e.g. Different role or team"
                        className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm ${focusRing}`}
                    />
                </div>
                <div className="flex justify-end gap-3">
                    <button type="button" autoFocus onClick={onClose} className={buttonSecondary}>
                        Cancel
                    </button>
                    <button type="submit" disabled={processing || reason.trim().length < 3} className={buttonPrimary}>
                        {processing ? 'Splitting...' : 'Split listing out'}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

export default function ClusterShow({ cluster, feed, members, explanations, workflow, urls }: ClusterShowPageProps) {
    const [splitTarget, setSplitTarget] = useState<ClusterMember | null>(null);

    return (
        <>
            <Head title={cluster.title} />
            <div>
                <Link href={urls.feed} className={`text-sm text-indigo-700 underline ${focusRing}`}>
                    ← Feed
                </Link>
                <h1 className="mt-2 text-2xl font-semibold">{cluster.title}</h1>
                <p className="mt-1 text-sm text-slate-700">
                    {cluster.employerName ?? 'Employer unknown'} · first seen <LocalTime value={cluster.firstSeenAt} /> · last active{' '}
                    <LocalTime value={cluster.lastActiveAt} />
                </p>

                {cluster.isClosed && (
                    <p role="status" className="mt-4 rounded-md border border-slate-300 bg-slate-100 px-4 py-2 text-sm text-slate-900">
                        <span aria-hidden="true">– </span>Every source has removed this vacancy, so it is no longer listed.
                    </p>
                )}

                {feed !== null ? (
                    <p className="mt-4 rounded-md border border-green-300 bg-green-50 px-4 py-2 text-sm text-green-900">
                        <span aria-hidden="true">✓ </span>In your feed with score {feed.score}, selected by {feed.presetName}. Status:{' '}
                        <span className="capitalize">{feed.workflowStatus}</span>.
                    </p>
                ) : (
                    <p role="status" className="mt-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                        <span aria-hidden="true">! </span>Not in your feed: no preset selects this vacancy. The explanation below says why for each preset.
                    </p>
                )}
            </div>

            <WorkflowPanel
                workflow={workflow}
                urls={urls}
                sources={members.map((member) => ({ listingId: member.listingId, sourceName: member.sourceName, isLive: member.isLive }))}
            />

            <h2 className="mt-8 text-lg font-semibold">Where it is listed</h2>
            <ul className="mt-3 flex flex-col gap-4">
                {members.map((member) => (
                    <MemberCard key={member.listingId} member={member} canSplit={members.length > 1} onRequestSplit={setSplitTarget} />
                ))}
            </ul>

            <SplitMemberDialog member={splitTarget} splitUrl={urls.split} onClose={() => setSplitTarget(null)} />

            <h2 className="mt-8 text-lg font-semibold">Why it matches, or does not</h2>
            <p className="mt-1 text-sm text-slate-700">
                What each of your presets decided, as stored when the listing was evaluated. Every rule that applied is listed with the exact
                values it used.
            </p>
            {explanations.length === 0 ? (
                <p className="mt-3 text-sm text-slate-700">You have no presets, so nothing has evaluated this vacancy.</p>
            ) : (
                <ul className="mt-3 flex flex-col gap-4">
                    {explanations.map((explanation) => (
                        <PresetSection key={explanation.presetId} explanation={explanation} />
                    ))}
                </ul>
            )}
        </>
    );
}
