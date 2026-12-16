import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import { Copy } from 'lucide-react';
import BackLink from '@/components/BackLink';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { LifecycleBadge, StatusPill } from '@/components/StatusBadges';
import type { DuplicatesComparePageProps, DuplicateSide } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function SideCard({ label, side, isSurvivor }: { label: string; side: DuplicateSide; isSurvivor: boolean }) {
    return (
        <section aria-label={label} className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{label}</span>
                    <span className="rounded-full border border-input bg-muted/40 px-2 py-0.5 text-xs font-medium text-foreground/90">
                        {side.sourceName}
                    </span>
                    <LifecycleBadge status={side.lifecycleStatus} />
                </div>
                {isSurvivor && (
                    <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                        Survives on merge
                    </span>
                )}
            </div>

            <h2 className="mt-2 text-lg font-semibold text-foreground">{side.title}</h2>
            <p className="mt-0.5 text-sm text-muted-foreground">
                {side.employerName ?? 'Employer unknown'}
                {side.employerIsAgency === true && <span className="ml-1 text-muted-foreground">(agency)</span>}
            </p>

            <dl className="mt-3 grid gap-y-1 text-sm">
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Work mode</dt>
                    <dd className="text-foreground">{side.workMode ?? 'unknown'}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Locations</dt>
                    <dd className="text-foreground">{side.locations.length === 0 ? 'unknown' : side.locations.join('; ')}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Salaries</dt>
                    <dd className="text-foreground">
                        {side.salaries.length === 0
                            ? 'unknown'
                            : side.salaries.map((salary) => `${salary.contractLabel ? `${salary.contractLabel}: ` : ''}${salary.formatted}`).join('; ')}
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Published</dt>
                    <dd className="text-foreground">
                        <LocalTime value={side.publishedAt} empty="unknown" />
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">First seen</dt>
                    <dd className="text-foreground">
                        <LocalTime value={side.firstSeenAt} />
                    </dd>
                </div>
                <div className="flex gap-2">
                    <dt className="text-muted-foreground">Workflow</dt>
                    <dd className="text-foreground">
                        <span className="capitalize">{side.workflowStatus}</span> · {side.noteCount} note(s) · {side.tagCount} tag(s)
                        {side.followUpOn !== null && ` · follow-up ${side.followUpOn}`}
                    </dd>
                </div>
            </dl>

            <div className="mt-4 flex flex-wrap gap-3 text-sm">
                {side.externalUrl !== null && (
                    <a href={side.externalUrl} target="_blank" rel="noopener noreferrer" className="link">
                        Original listing
                    </a>
                )}
                <Link href={side.urls.listing} className="link">
                    Snapshot history
                </Link>
                {side.urls.cluster !== null && (
                    <Link href={side.urls.cluster} className="link">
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
            <BackLink href={urls.index}>Back to possible duplicates</BackLink>
            <PageHeader
                title="Compare candidate pair"
                icon={Copy}
                description={
                    <>
                        Employer compatibility: <span className="font-medium text-foreground">{candidate.employerCompatibility}</span>
                        {candidate.agencyCapped && ' · Capped at review because an employer is an agency'}
                        {candidate.matchKind === 'strong_identity' && ' · Merged automatically: same employer and identical title'}
                    </>
                }
                actions={
                    <StatusPill tone="primary" className="px-3 py-1 text-sm">
                        Score {candidate.score} / 100 · {candidate.ruleVersion}
                    </StatusPill>
                }
            />

            {candidate.staleReason !== null && (
                <p role="status" className="mt-4 rounded-md border border-warning/30 bg-warning/10 px-4 py-2 text-sm text-warning">
                    {candidate.staleReason}
                </p>
            )}

            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <SideCard label="Left vacancy" side={left} isSurvivor={workflowPreview.survivorSide === 'left'} />
                <SideCard label="Right vacancy" side={right} isSurvivor={workflowPreview.survivorSide === 'right'} />
            </div>

            <section aria-label="Similarity evidence" className="mt-6 rounded-xl border bg-card p-5">
                <h2 className="text-base font-semibold">Similarity signals</h2>
                <p className="mt-1 text-sm text-muted-foreground">Missing evidence is scored as unknown (0 points) and never counts as agreement. A missing description lowers the bar for review.</p>
                <table className="data-table mt-3 text-left">
                    <caption>Score breakdown by similarity signal</caption>
                    <thead>
                        <tr>
                            <th scope="col">Signal</th>
                            <th scope="col">Evidence</th>
                            <th scope="col">Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        {signals.map((signal) => (
                            <tr key={signal.code}>
                                <th scope="row" className="py-2 pr-4 font-medium text-foreground">
                                    {signal.label}
                                </th>
                                <td className="py-2 pr-4 text-muted-foreground">
                                    {signal.unknown ? (
                                        <span className="inline-block rounded border border-input bg-muted px-2 py-0.5 text-xs font-medium text-foreground/90">
                                            Unknown
                                        </span>
                                    ) : null}{' '}
                                    {signal.summary}
                                </td>
                                <td className="whitespace-nowrap py-2 text-right font-medium text-foreground">
                                    {signal.score} / {signal.maxScore}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <section aria-label="Workflow outcome on merge" className="mt-6 rounded-xl border bg-card p-5">
                <h2 className="text-base font-semibold">What merging does to your workflow</h2>
                <p className="mt-1 text-sm text-foreground/90">{workflowPreview.summary}</p>
            </section>

            <section aria-label="Review decision" className="mt-6 rounded-xl border bg-card p-5">
                <h2 className="text-base font-semibold">Decision</h2>
                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        disabled={!candidate.canMerge || merging}
                        onClick={() => setConfirmOpen(true)}
                        className={buttonVariants()}
                    >
                        Same — merge vacancies
                    </button>
                    <button type="button" disabled={skipping || candidate.userDecision !== null} onClick={skip} className={buttonVariants({ variant: 'outline' })}>
                        {skipping ? 'Skipping...' : 'Skip for now'}
                    </button>
                </div>

                <form onSubmit={submitDifferent} className="mt-6 border-t border-border pt-4">
                    <label htmlFor={reasonId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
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
                            className="min-w-64 flex-1 field"
                        />
                        <button type="submit" disabled={differentForm.processing || candidate.userDecision === 'different'} className={buttonVariants({ variant: 'outline' })}>
                            Different — keep separate
                        </button>
                    </div>
                    {differentForm.errors.reason !== undefined && (
                        <p role="alert" className="mt-1 text-sm text-destructive">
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
