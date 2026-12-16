import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import LocalTime from '@/components/LocalTime';
import { LifecycleBadge } from '@/components/StatusBadges';
import type { DuplicatesComparePageProps, DuplicateSide } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

function SideCard({ label, side, isSurvivor }: { label: string; side: DuplicateSide; isSurvivor: boolean }) {
    return (
        <section aria-label={label} className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="text-xs font-semibold uppercase tracking-wide text-slate-600">{label}</span>
                    <span className="rounded-full border border-slate-300 bg-slate-50 px-2 py-0.5 text-xs font-medium text-slate-800">
                        {side.sourceName}
                    </span>
                    <LifecycleBadge status={side.lifecycleStatus} />
                </div>
                {isSurvivor && (
                    <span className="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-900">
                        Survives on merge
                    </span>
                )}
            </div>

            <h2 className="mt-2 text-lg font-semibold text-slate-900">{side.title}</h2>
            <p className="mt-0.5 text-sm text-slate-700">
                {side.employerName ?? 'Employer unknown'}
                {side.employerIsAgency === true && <span className="ml-1 text-slate-600">(agency)</span>}
            </p>

            <dl className="mt-3 grid gap-y-1 text-sm">
                <div className="flex gap-2">
                    <dt className="text-slate-600">Work mode</dt>
                    <dd className="text-slate-900">{side.workMode ?? 'unknown'}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Locations</dt>
                    <dd className="text-slate-900">{side.locations.length === 0 ? 'unknown' : side.locations.join('; ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Salaries</dt>
                    <dd className="text-slate-900">
                        {side.salaries.length === 0
                            ? 'unknown'
                            : side.salaries.map((salary) => `${salary.contractLabel ? `${salary.contractLabel}: ` : ''}${salary.formatted}`).join('; ')}
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Published</dt>
                    <dd className="text-slate-900">
                        <LocalTime value={side.publishedAt} empty="unknown" />
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">First seen</dt>
                    <dd className="text-slate-900">
                        <LocalTime value={side.firstSeenAt} />
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-slate-600">Workflow</dt>
                    <dd className="text-slate-900">
                        <span className="capitalize">{side.workflowStatus}</span> · {side.noteCount} note(s) · {side.tagCount} tag(s)
                        {side.followUpOn !== null && ` · follow-up ${side.followUpOn}`}
                    </dd>
                </div>
            </dl>

            <div className="mt-4 flex flex-wrap gap-3 text-sm">
                {side.externalUrl !== null && (
                    <a href={side.externalUrl} target="_blank" rel="noopener noreferrer" className={`font-medium text-indigo-700 underline ${focusRing}`}>
                        Original listing
                    </a>
                )}
                <Link href={side.urls.listing} className={`text-indigo-700 underline ${focusRing}`}>
                    Snapshot history
                </Link>
                {side.urls.cluster !== null && (
                    <Link href={side.urls.cluster} className={`text-indigo-700 underline ${focusRing}`}>
                        Open vacancy
                    </Link>
                )}
            </div>
        </section>
    );
}

export default function DuplicatesCompare({ candidate, left, right, signals, workflowPreview, urls }: DuplicatesComparePageProps) {
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [merging, setMerging] = useState(false);
    const [skipping, setSkipping] = useState(false);
    const reasonId = useId();

    const differentForm = useForm({
        reason: '',
    });

    const confirmMerge = () => {
        router.post(
            urls.same,
            { confirm: true },
            {
                onStart: () => setMerging(true),
                onFinish: () => {
                    setMerging(false);
                    setConfirmOpen(false);
                },
            },
        );
    };

    const submitDifferent = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        differentForm.post(urls.different);
    };

    const skip = () => {
        router.post(
            urls.skip,
            {},
            {
                onStart: () => setSkipping(true),
                onFinish: () => setSkipping(false),
            },
        );
    };

    const survivorLabel = workflowPreview.survivorSide === 'right' ? right.sourceName : left.sourceName;
    const absorbedLabel = workflowPreview.survivorSide === 'right' ? left.sourceName : right.sourceName;

    return (
        <>
            <Head title={`Compare candidate · score ${candidate.score}`} />
            <div>
                <Link href={urls.index} className={`text-sm text-indigo-700 underline ${focusRing}`}>
                    ← Possible duplicates
                </Link>
                <div className="mt-2 flex flex-wrap items-baseline justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Compare candidate pair</h1>
                    <span className="rounded-full border border-slate-300 bg-slate-50 px-3 py-1 text-sm font-semibold text-slate-900">
                        Score {candidate.score} / 100 · {candidate.ruleVersion}
                    </span>
                </div>
                <p className="mt-1 text-sm text-slate-700">
                    Employer compatibility: <span className="font-medium">{candidate.employerCompatibility}</span>
                    {candidate.agencyCapped && ' · Capped at review because an employer is an agency'}
                </p>
            </div>

            {candidate.staleReason !== null && (
                <p role="status" className="mt-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                    {candidate.staleReason}
                </p>
            )}

            <div className="mt-6 grid gap-4 lg:grid-cols-2">
                <SideCard label="Left vacancy" side={left} isSurvivor={workflowPreview.survivorSide === 'left'} />
                <SideCard label="Right vacancy" side={right} isSurvivor={workflowPreview.survivorSide === 'right'} />
            </div>

            <section aria-label="Similarity evidence" className="mt-6 rounded-lg border border-slate-200 bg-white p-4">
                <h2 className="text-lg font-semibold">Similarity signals</h2>
                <p className="mt-1 text-sm text-slate-700">Missing evidence is scored as unknown (0 points) and never counts as agreement.</p>
                <table className="mt-3 w-full text-left text-sm">
                    <caption className="sr-only">Score breakdown by similarity signal</caption>
                    <thead className="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-600">
                        <tr>
                            <th scope="col" className="py-2 pr-4">
                                Signal
                            </th>
                            <th scope="col" className="py-2 pr-4">
                                Evidence
                            </th>
                            <th scope="col" className="py-2 text-right">
                                Points
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200">
                        {signals.map((signal) => (
                            <tr key={signal.code}>
                                <th scope="row" className="py-2 pr-4 font-medium text-slate-900">
                                    {signal.label}
                                </th>
                                <td className="py-2 pr-4 text-slate-700">
                                    {signal.unknown ? (
                                        <span className="inline-block rounded border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-800">
                                            Unknown
                                        </span>
                                    ) : null}{' '}
                                    {signal.summary}
                                </td>
                                <td className="whitespace-nowrap py-2 text-right font-medium text-slate-900">
                                    {signal.score} / {signal.maxScore}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <section aria-label="Workflow outcome on merge" className="mt-6 rounded-lg border border-slate-200 bg-white p-4">
                <h2 className="text-lg font-semibold">What merging does to your workflow</h2>
                <p className="mt-1 text-sm text-slate-800">{workflowPreview.summary}</p>
            </section>

            <section aria-label="Review decision" className="mt-6 rounded-lg border border-slate-200 bg-white p-4">
                <h2 className="text-lg font-semibold">Decision</h2>
                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        disabled={!candidate.canMerge || merging}
                        onClick={() => setConfirmOpen(true)}
                        className={buttonPrimary}
                    >
                        Same — merge vacancies
                    </button>
                    <button type="button" disabled={skipping || candidate.userDecision !== null} onClick={skip} className={buttonSecondary}>
                        {skipping ? 'Skipping...' : 'Skip for now'}
                    </button>
                </div>

                <form onSubmit={submitDifferent} className="mt-6 border-t border-slate-200 pt-4">
                    <label htmlFor={reasonId} className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                        Why are these different vacancies?
                    </label>
                    <div className="mt-2 flex flex-wrap gap-3">
                        <input
                            id={reasonId}
                            type="text"
                            required
                            minLength={3}
                            maxLength={500}
                            value={differentForm.data.reason}
                            onChange={(event) => differentForm.setData('reason', event.target.value)}
                            placeholder="e.g. Different role seniority or separate teams"
                            className={`min-w-64 flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm ${focusRing}`}
                        />
                        <button type="submit" disabled={differentForm.processing || candidate.userDecision === 'different'} className={buttonSecondary}>
                            Different — keep separate
                        </button>
                    </div>
                    {differentForm.errors.reason !== undefined && (
                        <p role="alert" className="mt-1 text-sm text-red-800">
                            {differentForm.errors.reason}
                        </p>
                    )}
                </form>
            </section>

            <ConfirmDialog
                open={confirmOpen}
                title="Merge these vacancies?"
                description={`This merges ${absorbedLabel} into ${survivorLabel}, keeps every source link and snapshot, reconciles your workflow status (${workflowPreview.resultingStatus}), notes (${workflowPreview.combinedNoteCount}) and tags (${workflowPreview.combinedTagCount}), and records a permanent SAME override. You can split a listing back out later from the vacancy page.`}
                confirmLabel="Merge vacancies"
                confirmTone="primary"
                processing={merging}
                onConfirm={confirmMerge}
                onCancel={() => setConfirmOpen(false)}
            />
        </>
    );
}
