import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, ExternalLink, TriangleAlert } from 'lucide-react';
import { type FormEvent, type ReactNode, useId, useState } from 'react';
import BackLink from '@/components/BackLink';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { LifecycleBadge, StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DuplicatesComparePageProps, DuplicateSide } from '@/contracts/pages';

/** What a side's facts read as, so the two sides can be compared by what the page shows. */
function readFacts(side: DuplicateSide) {
    return {
        title: side.title,
        employer: side.employerName ?? 'Employer unknown',
        workMode: side.workMode ?? 'unknown',
        locations: side.locations.length === 0 ? 'unknown' : side.locations.join('; '),
        salaries:
            side.salaries.length === 0
                ? 'unknown'
                : side.salaries.map((salary) => `${salary.contractLabel ? `${salary.contractLabel}: ` : ''}${salary.formatted}`).join('; '),
        published: side.publishedAt ?? 'unknown',
    };
}

type Facts = ReturnType<typeof readFacts>;

function DiffersMark() {
    return (
        <span className="inline-flex items-center gap-1.5 text-xs font-medium text-warning">
            <span className="size-1.5 rounded-full bg-warning" aria-hidden="true" />
            differs
        </span>
    );
}

function FactRow({ term, differs = false, children }: { term: string; differs?: boolean; children: ReactNode }) {
    return (
        <div className="grid gap-x-4 gap-y-0.5 py-2.5 sm:grid-cols-[7rem_1fr_auto]">
            <dt className="text-xs leading-6 font-medium text-muted-foreground">{term}</dt>
            <dd className="min-w-0 text-sm leading-6 break-words text-foreground">{children}</dd>
            {differs && (
                <dd className="leading-6">
                    <DiffersMark />
                </dd>
            )}
        </div>
    );
}

function SideCard({ label, side, other, isSurvivor }: { label: string; side: DuplicateSide; other: DuplicateSide; isSurvivor: boolean }) {
    const facts = readFacts(side);
    const otherFacts = readFacts(other);
    const differs = (fact: keyof Facts) => facts[fact] !== otherFacts[fact];

    return (
        <section aria-label={label} className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5">
            <div className="flex flex-col gap-2.5">
                <span className="eyebrow">{label}</span>
                <div className="flex flex-wrap items-center gap-2">
                    <StatusPill tone="neutral">{side.sourceName}</StatusPill>
                    <LifecycleBadge status={side.lifecycleStatus} />
                    {isSurvivor && <StatusPill tone="primary">Survives on merge</StatusPill>}
                </div>
            </div>

            <div className="flex flex-col gap-0.5">
                <h2 className="text-lg leading-snug font-semibold text-foreground">{side.title}</h2>
                {differs('title') && <DiffersMark />}
                <p className="flex flex-wrap items-center gap-x-3 text-sm text-foreground-secondary">
                    <span>
                        {facts.employer}
                        {side.employerIsAgency === true && <span className="ml-1 text-muted-foreground">(agency)</span>}
                    </span>
                    {differs('employer') && <DiffersMark />}
                </p>
            </div>

            <dl className="divide-y divide-border-subtle border-t border-border-subtle">
                <FactRow term="Work mode" differs={differs('workMode')}>
                    {facts.workMode}
                </FactRow>
                <FactRow term="Locations" differs={differs('locations')}>
                    {facts.locations}
                </FactRow>
                <FactRow term="Salaries" differs={differs('salaries')}>
                    {facts.salaries}
                </FactRow>
                <FactRow term="Published" differs={differs('published')}>
                    <LocalTime value={side.publishedAt} empty="unknown" />
                </FactRow>
                <FactRow term="First seen">
                    <LocalTime value={side.firstSeenAt} />
                </FactRow>
                <FactRow term="Workflow">
                    <span className="capitalize">{side.workflowStatus}</span> · {side.noteCount} note(s) · {side.tagCount} tag(s)
                    {side.followUpOn !== null && ` · follow-up ${side.followUpOn}`}
                </FactRow>
            </dl>

            <div className="mt-auto flex flex-wrap gap-4 border-t border-border-subtle pt-3 text-sm">
                {side.externalUrl !== null && (
                    <a href={side.externalUrl} target="_blank" rel="noopener noreferrer" className="link inline-flex min-h-6 items-center gap-1">
                        <span>Original listing</span>
                        <ExternalLink className="size-3.5" aria-hidden="true" />
                    </a>
                )}
                <Link href={side.urls.listing} className="link inline-flex min-h-6 items-center">
                    Snapshot history
                </Link>
                {side.urls.cluster !== null && (
                    <Link href={side.urls.cluster} className="link inline-flex min-h-6 items-center">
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
                        <StatusPill tone="neutral" className="px-3 py-1 text-sm">
                            Score <span className="num">{candidate.score}</span> / 100 · {candidate.ruleVersion}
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
                <SideCard label="Left vacancy" side={left} other={right} isSurvivor={workflowPreview.survivorSide === 'left'} />
                <SideCard label="Right vacancy" side={right} other={left} isSurvivor={workflowPreview.survivorSide === 'right'} />
            </div>

            <div className="section-stack">
                <section aria-label="Similarity evidence" className="flex flex-col gap-3">
                    <div className="flex flex-col gap-1">
                        <h2 className="text-xl leading-7 font-semibold text-foreground">Similarity signals</h2>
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
                                    <td className="num text-right font-medium whitespace-nowrap text-foreground">
                                        {signal.score} / {signal.maxScore}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </DataTable>
                </section>

                <section aria-label="Workflow outcome on merge" className="flex flex-col gap-1.5">
                    <h2 className="text-xl leading-7 font-semibold text-foreground">What merging does to your workflow</h2>
                    <p className="max-w-[70ch] text-[0.9375rem] leading-7 text-foreground-secondary">{workflowPreview.summary}</p>
                </section>

                <section aria-label="Review decision" className="flex flex-col gap-5">
                    <h2 className="text-xl leading-7 font-semibold text-foreground">Decision</h2>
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
            </div>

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
