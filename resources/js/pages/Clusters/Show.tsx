import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import AiSummaryPanel from '@/components/AiSummaryPanel';
import LocalTime from '@/components/LocalTime';
import { CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Layers, type LucideIcon, SlidersHorizontal, TriangleAlert } from 'lucide-react';
import BackLink from '@/components/BackLink';
import EmptyState from '@/components/EmptyState';
import PageHeader from '@/components/PageHeader';
import AppliedMarker from '@/components/AppliedMarker';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import { Alert, AlertTitle } from '@/components/ui/alert';
import ReasonLine from '@/components/ReasonLine';
import { type BadgeTone, LifecycleBadge, StatusPill } from '@/components/StatusBadges';
import WorkflowPanel from '@/components/WorkflowPanel';
import type {
    ClusterMember,
    ClusterShowPageProps,
    ExplanationEvaluation,
    ExplanationStatus,
    PresetExplanationItem,
} from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

const statusBadges: Record<ExplanationStatus, { label: string; icon: LucideIcon; tone: BadgeTone }> = {
    selected: { label: 'Selects this vacancy', icon: CircleCheck, tone: 'success' },
    excluded: { label: 'Does not select this vacancy', icon: CircleX, tone: 'danger' },
    not_evaluated: { label: 'Not evaluated yet', icon: Clock, tone: 'info' },
    no_active_version: { label: 'No active version', icon: CircleDashed, tone: 'neutral' },
};

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="flex gap-2">
            <dt className="shrink-0 text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-foreground">{children}</dd>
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
    const isOwner = usePage().props.auth.user?.isOwner === true;

    return (
        <li className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                        {member.sourceName}
                        <LifecycleBadge status={member.lifecycleStatus} />
                        {member.isRepresentative && (
                            <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                Shown in the feed
                            </span>
                        )}
                    </h3>
                    {member.title !== null && <p className="mt-0.5 text-sm text-muted-foreground">{member.title}</p>}
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    {member.externalUrl !== null ? (
                        <a
                            href={member.externalUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="link"
                        >
                            Open the original listing<span className="sr-only"> on {member.sourceName} (opens in a new tab)</span>
                        </a>
                    ) : (
                        <span className="text-muted-foreground">{member.isLive ? 'No link available' : 'No longer listed by this source'}</span>
                    )}
                    {isOwner && (
                        <Link href={member.urls.listing} className="link">
                            Snapshot history
                            <span className="sr-only"> of the listing on {member.sourceName}</span>
                        </Link>
                    )}
                    {isOwner && canSplit && (
                        <button type="button" onClick={() => onRequestSplit(member)} className={buttonVariants({ variant: 'outline' })}>
                            Split this listing out
                        </button>
                    )}
                </div>
            </div>

            <dl className="mt-3 grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <Fact label="Employer">
                    {present(member.employerName)}
                    {member.employerIsAgency === true && <span className="ml-1 text-muted-foreground">(agency)</span>}
                </Fact>
                <Fact label="Role">{present(member.roleName)}</Fact>
                <Fact label="Seniority">{present(member.seniorityName)}</Fact>
                <Fact label="Work mode">
                    {present(member.workMode)}
                    {member.officeFrequency !== null && <span className="text-muted-foreground"> · {member.officeFrequency}</span>}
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
                    {member.similarityScore !== null && <span className="text-muted-foreground"> · score {member.similarityScore}</span>}
                    {member.matchKind === 'strong_identity' && <span className="text-muted-foreground"> · same employer and identical title</span>}
                </Fact>
            </dl>

            <section aria-label={`Salary on ${member.sourceName}`} className="mt-4">
                <h4 className="text-sm font-semibold">Salary</h4>
                {member.salaries.length === 0 ? (
                    <p className="mt-1 text-sm text-muted-foreground">This source does not publish a salary for the listing.</p>
                ) : (
                    <ul className="mt-1 flex flex-col gap-2">
                        {member.salaries.map((salary, index) => (
                            <li key={`${salary.formatted}-${index}`} className="text-sm">
                                <span className="font-medium text-foreground">
                                    {salary.contractLabel !== null ? `${salary.contractLabel}: ` : ''}
                                    {salary.formatted}
                                </span>
                                <span className="ml-2 text-xs text-muted-foreground">{salary.isExplicit ? 'stated by the source' : 'inferred'}</span>
                                {salary.notes.length > 0 && (
                                    <ul className="mt-0.5 list-disc pl-5 text-xs text-warning">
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
                            <li key={`${skill.name}-${skill.requirement}`} className="rounded border border-border bg-muted/40 px-1.5 py-0.5 text-xs text-foreground/90">
                                {skill.name} <span className="text-muted-foreground">· {skill.requirement}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {member.description !== null && member.description !== '' && (
                <details className="mt-4">
                    <summary className="cursor-pointer text-sm font-medium text-primary">Description from the source</summary>
                    <div className="mt-2 whitespace-pre-wrap break-words rounded-md bg-muted/40 p-3 text-sm text-foreground">{member.description}</div>
                </details>
            )}

            {member.ai !== null && <AiSummaryPanel ai={member.ai} sourceName={member.sourceName} />}
        </li>
    );
}

function EvaluationBlock({ evaluation, preset }: { evaluation: ExplanationEvaluation; preset: PresetExplanationItem }) {
    return (
        <div className="rounded-md border border-border bg-muted/40 p-3">
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h5 className="text-sm font-semibold">
                    {evaluation.sourceName}
                    {evaluation.isRepresentative && <span className="font-normal text-muted-foreground"> (shown in the feed)</span>}
                </h5>
                <span className="text-sm">
                    Score <span className="font-semibold">{evaluation.score}</span>
                    {preset.eligibilityThreshold !== null && (
                        <span className="text-muted-foreground">
                            {' '}
                            · selected from {preset.eligibilityThreshold}
                            {preset.notificationThreshold !== null && `, alert from ${preset.notificationThreshold}`}
                        </span>
                    )}
                </span>
                <span className={`text-sm font-medium ${evaluation.eligible ? 'text-success' : 'text-destructive'}`}>
                    {evaluation.eligible ? <CircleCheck className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" /> : <CircleX className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />}
                    {evaluation.eligible ? 'Eligible' : 'Excluded'}
                </span>
                {evaluation.decidedFeed && (
                    <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                        Put this vacancy in your feed
                    </span>
                )}
            </div>

            <h6 className="mt-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Why</h6>
            <ul className="mt-1 flex flex-col gap-1.5">
                {evaluation.reasons.map((reason, index) => (
                    <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                ))}
            </ul>

            <h6 className="mt-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Score breakdown</h6>
            <table className="data-table mt-1 max-w-md text-left">
                <caption>
                    Points per component for {evaluation.sourceName} under {preset.presetName}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">Component</th>
                        <th scope="col">Points</th>
                    </tr>
                </thead>
                <tbody>
                    {evaluation.components.map((component) => (
                        <tr key={component.component}>
                            <th scope="row" className="py-1 pr-4 font-normal">
                                {component.label}
                            </th>
                            <td className="py-1 text-right">
                                {component.points} <span className="text-muted-foreground">/ {component.maxPoints}</span>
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
                    <tr className="border-t border-input">
                        <th scope="row" className="py-1 pr-4 text-left font-semibold">
                            Score
                        </th>
                        <td className="py-1 text-right font-semibold">{evaluation.score}</td>
                    </tr>
                </tfoot>
            </table>
            <p className="mt-1 text-xs text-muted-foreground">
                {evaluation.componentPoints} from components, {evaluation.adjustmentPoints >= 0 ? '+' : ''}
                {evaluation.adjustmentPoints} from adjustments, kept between 0 and 100.
            </p>

            <p className="mt-2 text-xs text-muted-foreground">
                Evaluated <LocalTime value={evaluation.evaluatedAt} /> · matcher {evaluation.matcherVersion} · ranking {evaluation.rankingVersion} · dictionary{' '}
                {evaluation.dictionaryVersion}
            </p>
        </div>
    );
}

function PresetSection({ explanation }: { explanation: PresetExplanationItem }) {
    const badge = statusBadges[explanation.status];

    return (
        <li className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold">
                    <Link href={explanation.urls.preset} className="link">
                        {explanation.presetName}
                    </Link>
                    {explanation.versionNumber !== null && <span className="ml-2 text-sm font-normal text-muted-foreground">version {explanation.versionNumber}</span>}
                    {!explanation.enabled && <span className="ml-2 text-sm font-normal text-warning">disabled</span>}
                </h3>
                <StatusPill tone={badge.tone} icon={badge.icon}>
                    {badge.label}
                </StatusPill>
            </div>

            {explanation.status === 'no_active_version' && (
                <p className="mt-2 text-sm text-muted-foreground">This preset has no active version, so it has not looked at this vacancy.</p>
            )}
            {explanation.status === 'not_evaluated' && (
                <p className="mt-2 text-sm text-muted-foreground">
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
            className="m-auto w-full max-w-md rounded-xl border bg-popover p-6 text-popover-foreground shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm"
        >
            <h2 id={titleId} className="text-base font-semibold">
                Split this listing out?
            </h2>
            <p className="mt-2 text-sm text-muted-foreground">
                {member !== null
                    ? `${member.sourceName} (${member.title ?? 'listing'}) will become its own vacancy and be marked permanently different from the remaining listings so automation will not re-merge it. Your notes, tags and workflow status stay on this vacancy.`
                    : ''}
            </p>
            <form onSubmit={submit} className="mt-4 flex flex-col gap-4">
                <div>
                    <label htmlFor={reasonId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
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
                        className="mt-1 w-full field"
                    />
                </div>
                <div className="flex justify-end gap-3">
                    <button type="button" autoFocus onClick={onClose} className={buttonVariants({ variant: 'outline' })}>
                        Cancel
                    </button>
                    <button type="submit" disabled={processing || reason.trim().length < 3} className={buttonVariants()}>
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
            <BackLink href={urls.feed}>Back to feed</BackLink>
            <PageHeader
                title={cluster.title}
                icon={Layers}
                description={
                    <>
                        {cluster.employerName ?? 'Employer unknown'} · first seen <LocalTime value={cluster.firstSeenAt} /> · last
                        active <LocalTime value={cluster.lastActiveAt} />
                    </>
                }
                actions={
                    <BlockCompanyControl
                        employerId={cluster.employerId}
                        employerName={cluster.employerName}
                        block={cluster.block}
                        appearance="button"
                    />
                }
            >
                {cluster.block !== null && <BlockedBadge />}
            </PageHeader>

            <div className="flex flex-col gap-3">
                {workflow.appliedAt !== null && (
                    <AppliedMarker
                        on={workflow.appliedAt.slice(0, 10)}
                        via={members.find((member) => member.listingId === workflow.appliedListingId)?.sourceName ?? null}
                    />
                )}

                {cluster.isClosed && (
                    <Alert role="status">
                        <CircleMinus aria-hidden="true" />
                        <AlertTitle className="font-normal">Every source has removed this vacancy, so it is no longer listed.</AlertTitle>
                    </Alert>
                )}

                {feed !== null ? (
                    <Alert role="status" className="border-success/30 bg-success/10 text-success">
                        <CircleCheck aria-hidden="true" />
                        <AlertTitle className="font-normal text-foreground">
                            In your feed with score <span className="font-semibold text-success">{feed.score}</span>, selected by{' '}
                            {feed.presetName}. Status: <span className="capitalize">{feed.workflowStatus}</span>.
                        </AlertTitle>
                    </Alert>
                ) : (
                    <Alert role="status" className="border-warning/30 bg-warning/10 text-warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle className="font-normal text-foreground">
                            Not in your feed: no preset selects this vacancy. The explanation below says why for each preset.
                        </AlertTitle>
                    </Alert>
                )}
            </div>

            <WorkflowPanel
                workflow={workflow}
                urls={urls}
                sources={members.map((member) => ({ listingId: member.listingId, sourceName: member.sourceName, isLive: member.isLive }))}
            />

            <h2 className="mt-10 text-base font-semibold">Where it is listed</h2>
            <ul className="mt-3 flex flex-col gap-4">
                {members.map((member) => (
                    <MemberCard key={member.listingId} member={member} canSplit={members.length > 1} onRequestSplit={setSplitTarget} />
                ))}
            </ul>

            <SplitMemberDialog member={splitTarget} splitUrl={urls.split} onClose={() => setSplitTarget(null)} />

            <h2 className="mt-10 text-base font-semibold">Why it matches, or does not</h2>
            <p className="mt-1 text-sm text-muted-foreground">
                What each of your presets decided, as stored when the listing was evaluated. Every rule that applied is listed with the exact
                values it used.
            </p>
            {explanations.length === 0 ? (
                <EmptyState className="mt-3" icon={SlidersHorizontal} title="You have no presets, so nothing has evaluated this vacancy." />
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
