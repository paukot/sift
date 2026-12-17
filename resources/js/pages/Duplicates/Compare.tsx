import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, ExternalLink, TriangleAlert } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import BackLink from '@/components/BackLink';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import { FactItem, FactList } from '@/components/FactList';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { LifecycleBadge, StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DuplicatesComparePageProps, DuplicateSide } from '@/contracts/pages';

function SideCard({ label, side, isSurvivor }: { label: string; side: DuplicateSide; isSurvivor: boolean }) {
    return (
        <section aria-label={label} className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="eyebrow">{label}</span>
                    <StatusPill tone="neutral">{side.sourceName}</StatusPill>
                    <LifecycleBadge status={side.lifecycleStatus} />
                </div>
                {isSurvivor && <StatusPill tone="primary">Survives on merge</StatusPill>}
            </div>

            <div className="flex flex-col gap-0.5">
                <h2 className="text-lg font-semibold leading-snug text-foreground">{side.title}</h2>
                <p className="text-sm text-foreground-secondary">
                    {side.employerName ?? 'Employer unknown'}
                    {side.employerIsAgency === true && <span className="ml-1 text-muted-foreground">(agency)</span>}
                </p>
            </div>

            <FactList columns={2}>
                <FactItem term="Work mode" layout="inline">
                    {side.workMode ?? 'unknown'}
                </FactItem>
                <FactItem term="Locations" layout="inline">
                    {side.locations.length === 0 ? 'unknown' : side.locations.join('; ')}
                </FactItem>
                <FactItem term="Salaries" layout="inline" className="sm:col-span-2">
                    {side.salaries.length === 0
                        ? 'unknown'
                        : side.salaries.map((salary) => `${salary.contractLabel ? `${salary.contractLabel}: ` : ''}${salary.formatted}`).join('; ')}
                </FactItem>
                <FactItem term="Published" layout="inline">
                    <LocalTime value={side.publishedAt} empty="unknown" />
                </FactItem>
                <FactItem term="First seen" layout="inline">
                    <LocalTime value={side.firstSeenAt} />
                </FactItem>
                <FactItem term="Workflow" layout="inline" className="sm:col-span-2">
                    <span className="capitalize">{side.workflowStatus}</span> · {side.noteCount} note(s) · {side.tagCount} tag(s)
                    {side.followUpOn !== null && ` · follow-up ${side.followUpOn}`}
                </FactItem>
            </FactList>

            <div className="mt-auto flex flex-wrap gap-4 border-t border-border-subtle pt-3 text-sm">
                {side.externalUrl !== null && (
                    <a href={side.externalUrl} target="_blank" rel="noopener noreferrer" className="link inline-flex items-center gap-1">
                        <span>Original listing</span>
                        <ExternalLink className="size-3.5" aria-hidden="true" />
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

            <div className="flex flex-col gap-3">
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
            </div>

            {candidate.staleReason !== null && (
                <Alert role="status" variant="warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal">{candidate.staleReason}</AlertTitle>
                </Alert>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <SideCard label="Left vacancy" side={left} isSurvivor={workflowPreview.survivorSide === 'left'} />
                <SideCard label="Right vacancy" side={right} isSurvivor={workflowPreview.survivorSide === 'right'} />
            </div>

            <section aria-label="Similarity evidence" className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
                <div className="flex flex-col gap-1">
                    <h2 className="text-lg font-semibold tracking-tight text-foreground">Similarity signals</h2>
                    <p className="text-sm leading-6 text-muted-foreground">
                        Missing evidence is scored as unknown (0 points) and never counts as agreement. A missing description lowers the
                        bar for review.
                    </p>
                </div>
                <DataTable
                    embedded
                    density="compact"
                    label="Similarity signals table, scrollable"
                    caption="Score breakdown by similarity signal"
                >
                    <thead>
                        <tr>
                            <th scope="col">Signal</th>
                            <th scope="col">Evidence</th>
                            <th scope="col" className="text-right">
                                Points
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {signals.map((signal) => (
                            <tr key={signal.code}>
                                <th scope="row" className="font-medium text-foreground">
                                    {signal.label}
                                </th>
                                <td className="text-foreground-secondary">
                                    {signal.unknown ? <StatusPill tone="neutral" className="mr-2">Unknown</StatusPill> : null}
                                    {signal.summary}
                                </td>
                                <td className="text-right font-medium whitespace-nowrap tabular-nums text-foreground">
                                    {signal.score} / {signal.maxScore}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </DataTable>
            </section>

            <section aria-label="Workflow outcome on merge" className="flex flex-col gap-1.5 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
                <h2 className="text-lg font-semibold tracking-tight text-foreground">What merging does to your workflow</h2>
                <p className="max-w-[70ch] text-[0.9375rem] leading-7 text-foreground-secondary">{workflowPreview.summary}</p>
            </section>

            <section aria-label="Review decision" className="flex flex-col gap-5 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
                <h2 className="text-lg font-semibold tracking-tight text-foreground">Decision</h2>
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="button" disabled={!candidate.canMerge || merging} onClick={() => setConfirmOpen(true)}>
                        Same — merge vacancies
                    </Button>
                    <Button type="button" variant="outline" disabled={skipping || candidate.userDecision !== null} onClick={skip}>
                        {skipping ? 'Skipping…' : 'Skip for now'}
                    </Button>
                </div>

                <form onSubmit={submitDifferent} className="flex flex-col gap-3 border-t border-border-subtle pt-5">
                    <FormField
                        label="Why are these different vacancies?"
                        htmlFor={reasonId}
                        error={differentForm.errors.reason}
                        required
                    >
                        <div className="flex flex-wrap items-center gap-3">
                            <Input
                                id={reasonId}
                                type="text"
                                required
                                minLength={3}
                                maxLength={500}
                                value={differentForm.data.reason}
                                onChange={(event) => differentForm.setData('reason', event.target.value)}
                                placeholder="e.g. Different role seniority or separate teams"
                                aria-invalid={differentForm.errors.reason !== undefined}
                                className="min-w-64 flex-1"
                            />
                            <Button type="submit" variant="outline" disabled={differentForm.processing || candidate.userDecision === 'different'}>
                                Different — keep separate
                            </Button>
                        </div>
                    </FormField>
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
