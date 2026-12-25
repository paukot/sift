import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CircleCheck,
    CircleDashed,
    CircleMinus,
    CircleX,
    Clock,
    ExternalLink,
    Layers,
    LoaderCircle,
    type LucideIcon,
    SlidersHorizontal,
    TriangleAlert,
} from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import AiSummaryPanel from '@/components/AiSummaryPanel';
import AppliedMarker from '@/components/AppliedMarker';
import { AppliedBadge } from '@/components/ScoreTile';
import BackLink from '@/components/BackLink';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import { FactItem, FactList } from '@/components/FactList';
import FormField from '@/components/FormField';
import KeptAdSection from '@/components/KeptAdSection';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import ReasonLine from '@/components/ReasonLine';
import SavedAnswers from '@/components/SavedAnswers';
import SectionHeader from '@/components/SectionHeader';
import { type BadgeTone, LifecycleBadge, StatusPill } from '@/components/StatusBadges';
import TechChip from '@/components/TechChip';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { AboutCompany, VacancyDescription, VacancyFacts, VacancySkills } from '@/components/VacancyDetails';
import WorkflowPanel from '@/components/WorkflowPanel';
import type {
    ClusterMember,
    ClusterShowPageProps,
    ExplanationEvaluation,
    ExplanationStatus,
    PresetExplanationItem,
} from '@/contracts/pages';

const statusBadges: Record<ExplanationStatus, { label: string; icon: LucideIcon; tone: BadgeTone }> = {
    selected: { label: 'Selects this vacancy', icon: CircleCheck, tone: 'success' },
    excluded: { label: 'Does not select this vacancy', icon: CircleX, tone: 'danger' },
    not_evaluated: { label: 'Not evaluated yet', icon: Clock, tone: 'info' },
    no_active_version: { label: 'No active version', icon: CircleDashed, tone: 'neutral' },
};

const decisionLabels: Record<string, string> = {
    exact: 'Exact listing',
    automatic: 'Auto-merged',
    suggested_confirmed: 'Confirmed merge',
    manual: 'Manual decision',
};

function MemberCard({ member, canSplit, onRequestSplit }: { member: ClusterMember; canSplit: boolean; onRequestSplit: (member: ClusterMember) => void }) {
    const present = (text: string | null, fallback = 'not stated') => text ?? fallback;
    const isAdmin = usePage().props.auth.user?.isAdmin === true;

    return (
        <li className="flex flex-col gap-5 p-5 sm:p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h3 className="flex flex-wrap items-center gap-2 text-base font-semibold text-foreground">
                        <span>{member.sourceName}</span>
                        <LifecycleBadge status={member.lifecycleStatus} />
                        {member.isRepresentative && <StatusPill tone="primary">Shown in the feed</StatusPill>}
                    </h3>
                    {member.title !== null && <p className="text-sm text-muted-foreground">{member.title}</p>}
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    {member.externalUrl !== null ? (
                        <a href={member.externalUrl} target="_blank" rel="noopener noreferrer" className="link inline-flex min-h-6 items-center gap-1">
                            <span>Open the original listing</span>
                            <ExternalLink className="size-3.5" aria-hidden="true" />
                            <span className="sr-only"> on {member.sourceName} (opens in a new tab)</span>
                        </a>
                    ) : (
                        <span className="text-muted-foreground">{member.isLive ? 'No link available' : 'No longer listed by this source'}</span>
                    )}
                    {isAdmin && (
                        <Link href={member.urls.listing} className="link inline-flex min-h-6 items-center">
                            Snapshot history
                            <span className="sr-only"> of the listing on {member.sourceName}</span>
                        </Link>
                    )}
                    {isAdmin && canSplit && (
                        <Button type="button" variant="outline" size="sm" onClick={() => onRequestSplit(member)}>
                            Split this listing out
                        </Button>
                    )}
                </div>
            </div>

            <FactList columns={2}>
                <FactItem term="Employer" layout="inline">
                    {present(member.employerName)}
                    {member.employerIsAgency === true && <span className="ml-1 text-muted-foreground">(agency)</span>}
                </FactItem>
                <FactItem term="Role" layout="inline">
                    {present(member.roleName)}
                </FactItem>
                <FactItem term="Seniority" layout="inline">
                    {present(member.seniorityName)}
                </FactItem>
                <FactItem term="Work mode" layout="inline">
                    {present(member.workMode)}
                    {member.officeFrequency !== null && <span className="text-muted-foreground"> · {member.officeFrequency}</span>}
                </FactItem>
                <FactItem term="Locations" layout="inline">
                    {member.locations.length === 0 ? 'not stated' : member.locations.join('; ')}
                </FactItem>
                <FactItem term="Languages" layout="inline">
                    {member.languages.length === 0 ? 'not stated' : member.languages.join(', ')}
                </FactItem>
                <FactItem term="Published" layout="inline">
                    <LocalTime value={member.publishedAt} empty="not stated" />
                </FactItem>
                <FactItem term="First seen" layout="inline">
                    <LocalTime value={member.firstSeenAt} />
                </FactItem>
                <FactItem term="Last seen" layout="inline">
                    <LocalTime value={member.lastSeenAt} />
                </FactItem>
                <FactItem term="Snapshot" layout="inline">
                    {member.snapshotNumber === null ? 'none yet' : `${member.snapshotNumber} of ${member.snapshotCount}`}
                </FactItem>
                <FactItem term="Membership" layout="inline" className="sm:col-span-2">
                    {decisionLabels[member.decisionType] ?? member.decisionType}
                    {member.similarityScore !== null && <span className="text-muted-foreground"> · score {member.similarityScore}</span>}
                    {member.matchKind === 'strong_identity' && <span className="text-muted-foreground"> · same employer and identical title</span>}
                </FactItem>
            </FactList>

            <section aria-label={`Salary on ${member.sourceName}`} className="flex flex-col gap-1.5 border-t border-border-subtle pt-4">
                <h4 className="text-sm font-semibold text-foreground">Salary</h4>
                {member.salaries.length === 0 ? (
                    <p className="text-sm leading-6 text-muted-foreground">This source does not publish a salary for the listing.</p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {member.salaries.map((salary, index) => (
                            <li key={`${salary.formatted}-${index}`} className="text-sm leading-6">
                                <span className="num text-[13px] font-medium text-foreground">
                                    {salary.contractLabel !== null ? `${salary.contractLabel}: ` : ''}
                                    {salary.formatted}
                                </span>
                                <span className="ml-2 text-xs text-muted-foreground">{salary.isExplicit ? 'stated by the source' : 'inferred'}</span>
                                {salary.notes.length > 0 && (
                                    <ul className="mt-1 list-disc pl-5 text-xs leading-5 text-warning">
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
                <section aria-label={`Skills on ${member.sourceName}`} className="flex flex-col gap-2">
                    <h4 className="text-sm font-semibold text-foreground">Skills</h4>
                    <ul className="flex flex-wrap gap-1.5">
                        {member.skills.map((skill) => (
                            <li key={`${skill.name}-${skill.requirement}`}>
                                <TechChip>
                                    {skill.name}
                                    <span className="ml-1 text-muted-foreground">· {skill.requirement}</span>
                                </TechChip>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {member.description !== null && member.description !== '' && (
                <details>
                    <summary className="text-sm font-medium text-ring">Description from the source</summary>
                    <div className="mt-3 max-w-[70ch] whitespace-pre-wrap break-words rounded-lg bg-surface-subtle p-4 text-[0.9375rem] leading-7 text-foreground-secondary">
                        {member.description}
                    </div>
                </details>
            )}

            {member.ai !== null && <AiSummaryPanel ai={member.ai} sourceName={member.sourceName} />}
        </li>
    );
}

function EvaluationBlock({ evaluation, preset }: { evaluation: ExplanationEvaluation; preset: PresetExplanationItem }) {
    return (
        <div className="flex flex-col gap-4 border-t border-border-subtle pt-4">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h4 className="text-sm font-semibold text-foreground">
                    {evaluation.sourceName}
                    {evaluation.isRepresentative && <span className="font-normal text-muted-foreground"> (shown in the feed)</span>}
                </h4>
                <span className="text-sm text-foreground-secondary">
                    Score <span className="num font-medium text-foreground">{evaluation.score}</span>
                    {preset.eligibilityThreshold !== null && (
                        <span className="text-muted-foreground">
                            {' '}
                            · selected from {preset.eligibilityThreshold}
                            {preset.notificationThreshold !== null && `, alert from ${preset.notificationThreshold}`}
                        </span>
                    )}
                </span>
                <StatusPill tone={evaluation.eligible ? 'success' : 'danger'} icon={evaluation.eligible ? CircleCheck : CircleX}>
                    {evaluation.eligible ? 'Eligible' : 'Excluded'}
                </StatusPill>
                {evaluation.decidedFeed && <StatusPill tone="primary">Put this vacancy in your feed</StatusPill>}
            </div>

            <div className="flex flex-col gap-2">
                <h6 className="eyebrow">Why</h6>
                <ul className="flex flex-col gap-2">
                    {evaluation.reasons.map((reason, index) => (
                        <ReasonLine key={`${reason.code}-${index}`} reason={reason} />
                    ))}
                </ul>
            </div>

            <div className="flex flex-col gap-2">
                <h6 className="eyebrow">Score breakdown</h6>
                <DataTable
                    embedded
                    density="compact"
                    label={`Score breakdown for ${evaluation.sourceName}`}
                    caption={`Points per component for ${evaluation.sourceName} under ${preset.presetName}`}
                    className="max-w-lg"
                >
                    <thead>
                        <tr>
                            <th scope="col">Component</th>
                            <th scope="col" className="text-right">
                                Points
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {evaluation.components.map((component) => (
                            <tr key={component.component}>
                                <th scope="row">{component.label}</th>
                                <td className="num text-right">
                                    {component.points} <span className="text-muted-foreground">/ {component.maxPoints}</span>
                                </td>
                            </tr>
                        ))}
                        {evaluation.adjustments.map((adjustment) => (
                            <tr key={adjustment.code}>
                                <th scope="row">{adjustment.label}</th>
                                <td className="num text-right">
                                    {adjustment.points > 0 ? `+${adjustment.points}` : adjustment.points}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr className="border-t border-border">
                            <th scope="row" className="px-3 py-2.5 text-left font-semibold text-foreground">
                                Score
                            </th>
                            <td className="px-3 py-2.5 num text-right font-medium text-foreground">{evaluation.score}</td>
                        </tr>
                    </tfoot>
                </DataTable>
                <p className="text-xs leading-5 text-muted-foreground">
                    {evaluation.componentPoints} from components, {evaluation.adjustmentPoints >= 0 ? '+' : ''}
                    {evaluation.adjustmentPoints} from adjustments, kept between 0 and 100.
                </p>
            </div>

            <p className="text-xs leading-5 text-muted-foreground">
                Evaluated <LocalTime value={evaluation.evaluatedAt} /> · matcher {evaluation.matcherVersion} · ranking {evaluation.rankingVersion} · dictionary{' '}
                {evaluation.dictionaryVersion}
            </p>
        </div>
    );
}

function PresetSection({ explanation }: { explanation: PresetExplanationItem }) {
    const badge = statusBadges[explanation.status];

    return (
        <li className="flex flex-col gap-4 p-5 sm:p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold">
                    <Link href={explanation.urls.preset} className="link">
                        {explanation.presetName}
                    </Link>
                    {explanation.versionNumber !== null && (
                        <span className="ml-2 text-sm font-normal text-muted-foreground">version {explanation.versionNumber}</span>
                    )}
                    {!explanation.enabled && <span className="ml-2 text-sm font-normal text-warning">disabled</span>}
                </h3>
                <StatusPill tone={badge.tone} icon={badge.icon}>
                    {badge.label}
                </StatusPill>
            </div>

            {explanation.status === 'no_active_version' && (
                <p className="text-sm leading-6 text-muted-foreground">
                    This preset has no active version, so it has not looked at this vacancy.
                </p>
            )}
            {explanation.status === 'not_evaluated' && (
                <p className="text-sm leading-6 text-muted-foreground">
                    This version is active but has not evaluated this vacancy yet. The recalculation runs in the background; reload in a moment.
                </p>
            )}

            {explanation.evaluations.length > 0 && (
                <div className="flex flex-col gap-3">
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
    const reasonId = useId();
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);

    const handleOpenChange = (open: boolean) => {
        if (!open) {
            onClose();
        } else {
            setReason('');
        }
    };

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
                onSuccess: () => {
                    setReason('');
                    onClose();
                },
            },
        );
    };

    return (
        <Dialog open={member !== null} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Split this listing out?</DialogTitle>
                    <DialogDescription>
                        {member !== null
                            ? `${member.sourceName} (${member.title ?? 'listing'}) will become its own vacancy and be marked permanently different from the remaining listings so automation will not re-merge it. Your notes, tags and workflow status stay on this vacancy.`
                            : ''}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <FormField label="Reason" htmlFor={reasonId} required>
                        <Input
                            id={reasonId}
                            type="text"
                            required
                            minLength={3}
                            maxLength={500}
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            placeholder="e.g. Different role or team"
                        />
                    </FormField>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing || reason.trim().length < 3}>
                            {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                            {processing ? 'Splitting…' : 'Split listing out'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ClusterShow({ cluster, skillFit, company, feed, members, explanations, workflow, keptAd, urls }: ClusterShowPageProps) {
    const [splitTarget, setSplitTarget] = useState<ClusterMember | null>(null);

    return (
        <>
            <Head title={cluster.title} />

            <div className="flex flex-col gap-3">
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
            </div>

            <div className="flex flex-col gap-3">
                {workflow.appliedAt !== null && (
                    <AppliedMarker
                        on={workflow.appliedAt.slice(0, 10)}
                        via={members.find((member) => member.listingId === workflow.appliedListingId)?.sourceName ?? null}
                    />
                )}

                {cluster.isClosed && (
                    <Alert role="status" variant="info">
                        <CircleMinus aria-hidden="true" />
                        <AlertTitle className="font-normal">Every source has removed this vacancy, so it is no longer listed.</AlertTitle>
                    </Alert>
                )}

                {feed !== null ? (
                    <Alert role="status" variant="success">
                        <CircleCheck aria-hidden="true" />
                        <AlertTitle className="font-normal">
                            In your feed with score <span className="num font-medium text-success">{feed.score}</span>
                            {workflow.isApplied && (
                                <>
                                    {' '}
                                    <AppliedBadge className="align-middle" />
                                </>
                            )}
                            , selected by {feed.presetName}. Status: <span className="capitalize">{feed.workflowStatus}</span>.
                        </AlertTitle>
                    </Alert>
                ) : (
                    <Alert role="status" variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle className="font-normal">
                            Not in your feed: no preset selects this vacancy. The explanation below says why for each preset.
                        </AlertTitle>
                    </Alert>
                )}
            </div>

            {/* The workflow comes first in reading order and stands beside the listings once there is room. */}
            <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="side-rail flex flex-col gap-6 xl:col-start-2 xl:row-start-1">
                    <WorkflowPanel
                        workflow={workflow}
                        urls={urls}
                        sources={members.map((member) => ({ listingId: member.listingId, sourceName: member.sourceName, isLive: member.isLive }))}
                    />
                    <SavedAnswers level={2} className="rounded-xl border border-border bg-card p-5" />
                </div>

                <div className="section-stack min-w-0 xl:col-start-1 xl:row-start-1">
                    <section aria-label="About this job" className="flex flex-col gap-8">
                        <VacancyFacts cluster={cluster} members={members} />
                        <VacancySkills skillFit={skillFit} members={members} level={2} />
                        <VacancyDescription members={members} level={2} />
                        {company !== null && cluster.employerName !== null && (
                            <AboutCompany name={cluster.employerName} company={company} level={2} />
                        )}
                    </section>

                    {keptAd !== null && (
                        <KeptAdSection ad={keptAd} startsOpen={members.every((member) => member.description === null || member.description === '')} />
                    )}

                    <section aria-labelledby="members-heading" className="flex flex-col gap-4">
                        <SectionHeader id="members-heading" title="Where it is listed" />
                        <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                            {members.map((member) => (
                                <MemberCard
                                    key={member.listingId}
                                    member={member}
                                    canSplit={members.length > 1}
                                    onRequestSplit={(next) => setSplitTarget(next)}
                                />
                            ))}
                        </ul>
                    </section>

                    <section aria-labelledby="explanations-heading" className="flex flex-col gap-4">
                        <SectionHeader
                            id="explanations-heading"
                            title="Why it matches, or does not"
                            description="What each of your presets decided, as stored when the listing was evaluated. Every rule that applied is listed with the exact values it used."
                        />
                        {explanations.length === 0 ? (
                            <EmptyState icon={SlidersHorizontal} title="You have no presets, so nothing has evaluated this vacancy." />
                        ) : (
                            <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                                {explanations.map((explanation) => (
                                    <PresetSection key={explanation.presetId} explanation={explanation} />
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>

            <SplitMemberDialog
                key={splitTarget?.listingId ?? 'closed'}
                member={splitTarget}
                splitUrl={urls.split}
                onClose={() => setSplitTarget(null)}
            />
        </>
    );
}
