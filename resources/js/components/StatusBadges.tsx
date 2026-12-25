import {
    CircleCheck,
    CircleDashed,
    CircleDot,
    CircleMinus,
    CircleX,
    Clock,
    LoaderCircle,
    type LucideIcon,
    ShieldCheck,
    TriangleAlert,
} from 'lucide-react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type {
    ChangeMateriality,
    CircuitState,
    LifecycleStatus,
    ObservationResult,
    PolicyReviewState,
    RunStatus,
    SourceHealthState,
} from '@/contracts/pages';
import {
    circuitMeanings,
    explain,
    healthMeanings,
    type LabelMeaning,
    policyStatusMeaning,
    policyVersionText,
    reviewMeanings,
    runStatusMeanings,
} from '@/lib/labels';
import { cn } from '@/lib/utils';

export type BadgeTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'primary';

/** A hairline pill on the canvas: the icon, the text and the ring carry the tone. Info is neutral with brighter text. */
export const badgeToneClasses: Record<BadgeTone, string> = {
    success: 'bg-background text-success ring-success/35',
    warning: 'bg-background text-warning ring-warning/35',
    danger: 'bg-background text-destructive ring-destructive/45',
    info: 'bg-background text-foreground ring-border',
    neutral: 'bg-background text-muted-foreground ring-border',
    primary: 'bg-background text-primary ring-primary/35',
};

type BadgeSpec = {
    label: string;
    icon: LucideIcon;
    tone: BadgeTone;
    spin?: boolean;
};

const healthBadges: Record<SourceHealthState, BadgeSpec> = {
    healthy: { label: 'Healthy', icon: CircleCheck, tone: 'success' },
    degraded: { label: 'Degraded', icon: TriangleAlert, tone: 'warning' },
    blocked: { label: 'Blocked', icon: CircleX, tone: 'danger' },
    disabled: { label: 'Disabled', icon: CircleMinus, tone: 'neutral' },
    never_run: { label: 'Never run', icon: CircleDashed, tone: 'info' },
};

const runBadges: Record<RunStatus, BadgeSpec> = {
    queued: { label: 'Queued', icon: Clock, tone: 'info' },
    running: { label: 'Running', icon: LoaderCircle, tone: 'info', spin: true },
    succeeded: { label: 'Succeeded', icon: CircleCheck, tone: 'success' },
    partial: { label: 'Partial', icon: TriangleAlert, tone: 'warning' },
    failed: { label: 'Failed', icon: CircleX, tone: 'danger' },
    blocked: { label: 'Blocked', icon: CircleX, tone: 'danger' },
    cancelled: { label: 'Cancelled', icon: CircleMinus, tone: 'neutral' },
};

const reviewBadges: Record<Exclude<PolicyReviewState, 'current'>, BadgeSpec> = {
    due_soon: { label: 'Review due soon', icon: TriangleAlert, tone: 'warning' },
    expired: { label: 'Review expired', icon: CircleX, tone: 'danger' },
};

const circuitBadges: Record<CircuitState, BadgeSpec> = {
    closed: { label: 'Circuit closed', icon: CircleCheck, tone: 'success' },
    half_open: { label: 'Circuit half-open', icon: TriangleAlert, tone: 'warning' },
    open: { label: 'Circuit open', icon: CircleX, tone: 'danger' },
};

const lifecycleBadges: Record<LifecycleStatus, BadgeSpec> = {
    active: { label: 'Active', icon: CircleCheck, tone: 'success' },
    stale: { label: 'Stale', icon: TriangleAlert, tone: 'warning' },
    removed: { label: 'Removed', icon: CircleMinus, tone: 'neutral' },
};

const materialityBadges: Record<ChangeMateriality, BadgeSpec> = {
    material: { label: 'Material', icon: TriangleAlert, tone: 'warning' },
    minor: { label: 'Minor', icon: CircleDot, tone: 'neutral' },
};

const observationResultBadges: Record<ObservationResult, BadgeSpec> = {
    present: { label: 'Present', icon: CircleCheck, tone: 'success' },
    absent: { label: 'Absent', icon: CircleMinus, tone: 'neutral' },
    blocked: { label: 'Blocked', icon: CircleX, tone: 'danger' },
    malformed: { label: 'Malformed', icon: TriangleAlert, tone: 'warning' },
    unavailable: { label: 'Unavailable', icon: TriangleAlert, tone: 'warning' },
};

type StatusPillProps = {
    tone: BadgeTone;
    icon?: LucideIcon;
    spin?: boolean;
    className?: string;
    children: React.ReactNode;
};

/**
 * A pill with a hairline edge. The state is always spelled out next to its icon, so colour is never the only signal.
 */
export function StatusPill({ tone, icon: Icon, spin = false, className, children }: StatusPillProps) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
                badgeToneClasses[tone],
                className,
            )}
        >
            {Icon !== undefined && (
                <Icon className={cn('size-3.5 shrink-0', spin && 'animate-spin motion-reduce:animate-none')} aria-hidden="true" />
            )}
            {children}
        </span>
    );
}

/**
 * A pill whose meaning shows on hover and on keyboard focus. The pill is a tab stop for that reason; the explanation is
 * the tooltip's text, which assistive technology reads as the pill's description.
 */
export function ExplainedPill({ explanation, ...pill }: StatusPillProps & { explanation: string }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span tabIndex={0} className="inline-flex w-fit cursor-help rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <StatusPill {...pill} />
                </span>
            </TooltipTrigger>
            <TooltipContent className="max-w-xs text-pretty">{explanation}</TooltipContent>
        </Tooltip>
    );
}

function Badge({ spec, meaning }: { spec: BadgeSpec; meaning?: LabelMeaning }) {
    if (meaning === undefined) {
        return (
            <StatusPill tone={spec.tone} icon={spec.icon} spin={spec.spin}>
                {spec.label}
            </StatusPill>
        );
    }

    return (
        <ExplainedPill tone={spec.tone} icon={spec.icon} spin={spec.spin} explanation={explain(meaning)}>
            {spec.label}
        </ExplainedPill>
    );
}

export function HealthBadge({ state }: { state: SourceHealthState }) {
    return <Badge spec={healthBadges[state]} meaning={healthMeanings[state]} />;
}

/** The tone a health state is drawn in, for stat cards that sit beside the badges. */
export function healthTone(state: SourceHealthState): BadgeTone {
    return healthBadges[state].tone;
}

export function healthIcon(state: SourceHealthState): LucideIcon {
    return healthBadges[state].icon;
}

export function healthLabel(state: SourceHealthState): string {
    return healthBadges[state].label;
}

export function RunStatusBadge({ status }: { status: RunStatus }) {
    return <Badge spec={runBadges[status]} meaning={runStatusMeanings[status]} />;
}

export function ReviewBadge({ state }: { state: PolicyReviewState }) {
    return state === 'current' ? null : <Badge spec={reviewBadges[state]} meaning={reviewMeanings[state]} />;
}

export function CircuitBadge({ state }: { state: CircuitState }) {
    return <Badge spec={circuitBadges[state]} meaning={circuitMeanings[state]} />;
}

/** The policy status and version of a source, for example "APPROVED v3", both explained in the tooltip. */
export function PolicyBadge({ status, version }: { status: string; version: number }) {
    const tone: BadgeTone = status === 'APPROVED' ? 'success' : status === 'RESTRICTED' ? 'info' : 'warning';

    return (
        <ExplainedPill tone={tone} icon={ShieldCheck} explanation={`${explain(policyStatusMeaning(status))} ${policyVersionText(version)}`}>
            {status} <span className="num font-normal">v{version}</span>
        </ExplainedPill>
    );
}

export function LifecycleBadge({ status }: { status: LifecycleStatus }) {
    return <Badge spec={lifecycleBadges[status]} />;
}

export function MaterialityBadge({ materiality }: { materiality: ChangeMateriality }) {
    return <Badge spec={materialityBadges[materiality]} />;
}

export function ObservationResultBadge({ result }: { result: ObservationResult }) {
    return <Badge spec={observationResultBadges[result]} />;
}

const workflowToneMap: Record<string, BadgeTone> = {
    new: 'info',
    seen: 'neutral',
    saved: 'primary',
    applied: 'success',
    dismissed: 'neutral',
    archived: 'neutral',
};

export function WorkflowStatusBadge({ status, className }: { status: string; className?: string }) {
    return (
        <StatusPill tone={workflowToneMap[status] ?? 'info'} className={cn('capitalize', className)}>
            {status}
        </StatusPill>
    );
}

const outboxStatuses: Record<string, { tone: BadgeTone; label: string }> = {
    SENT: { tone: 'success', label: 'Sent' },
    PENDING: { tone: 'neutral', label: 'Waiting to send' },
    DEFERRED_QUIET_HOURS: { tone: 'warning', label: 'Waiting for quiet hours to end' },
    SENDING: { tone: 'primary', label: 'Sending' },
    RETRYABLE_FAILURE: { tone: 'warning', label: 'Failed, will retry' },
    PERMANENT_FAILURE: { tone: 'danger', label: 'Failed' },
    SUPPRESSED_DUPLICATE: { tone: 'neutral', label: 'Skipped, already sent' },
    SUPPRESSED_COOLDOWN: { tone: 'neutral', label: 'Held back' },
};

export function OutboxStatusBadge({ status }: { status: string }) {
    const known = outboxStatuses[status];

    return <StatusPill tone={known?.tone ?? 'neutral'}>{known?.label ?? status}</StatusPill>;
}

export function ChannelTypeBadge({ type }: { type: string }) {
    return (
        <StatusPill tone={type === 'discord_dm' ? 'info' : 'neutral'}>
            {type === 'discord_dm' ? 'Discord DM' : 'Discord webhook'}
        </StatusPill>
    );
}
