import {
    CircleCheck,
    CircleDashed,
    CircleDot,
    CircleMinus,
    CircleX,
    Clock,
    LoaderCircle,
    type LucideIcon,
    TriangleAlert,
} from 'lucide-react';
import type {
    ChangeMateriality,
    CircuitState,
    LifecycleStatus,
    ObservationResult,
    PolicyReviewState,
    RunStatus,
    SourceHealthState,
} from '@/contracts/pages';
import { cn } from '@/lib/utils';

export type BadgeTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'primary';

/** Tinted fills that read on the dark card colour; the text clears 4.5:1 against the tint. */
export const badgeToneClasses: Record<BadgeTone, string> = {
    success: 'bg-success/12 text-success ring-success/25',
    warning: 'bg-warning/12 text-warning ring-warning/25',
    danger: 'bg-destructive/12 text-destructive ring-destructive/25',
    info: 'bg-info/12 text-info ring-info/25',
    neutral: 'bg-muted text-muted-foreground ring-border',
    primary: 'bg-primary/12 text-primary ring-primary/25',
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
 * A rounded, tinted label. The state is always spelled out next to its icon, so colour is never the only signal.
 */
export function StatusPill({ tone, icon: Icon, spin = false, className, children }: StatusPillProps) {
    return (
        <span
            className={cn(
                'inline-flex w-fit items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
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

function Badge({ spec }: { spec: BadgeSpec }) {
    return (
        <StatusPill tone={spec.tone} icon={spec.icon} spin={spec.spin}>
            {spec.label}
        </StatusPill>
    );
}

export function HealthBadge({ state }: { state: SourceHealthState }) {
    return <Badge spec={healthBadges[state]} />;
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
    return <Badge spec={runBadges[status]} />;
}

export function ReviewBadge({ state }: { state: PolicyReviewState }) {
    return state === 'current' ? null : <Badge spec={reviewBadges[state]} />;
}

export function CircuitBadge({ state }: { state: CircuitState }) {
    return <Badge spec={circuitBadges[state]} />;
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
