import type {
    ChangeMateriality,
    CircuitState,
    LifecycleStatus,
    ObservationResult,
    PolicyReviewState,
    RunStatus,
    SourceHealthState,
} from '@/contracts/pages';

type BadgeSpec = {
    label: string;
    symbol: string;
    classes: string;
};

const healthBadges: Record<SourceHealthState, BadgeSpec> = {
    healthy: { label: 'Healthy', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    degraded: { label: 'Degraded', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    blocked: { label: 'Blocked', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    disabled: { label: 'Disabled', symbol: '–', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
    never_run: { label: 'Never run', symbol: '○', classes: 'border-sky-300 bg-sky-50 text-sky-900' },
};

const runBadges: Record<RunStatus, BadgeSpec> = {
    queued: { label: 'Queued', symbol: '…', classes: 'border-sky-300 bg-sky-50 text-sky-900' },
    running: { label: 'Running', symbol: '▶', classes: 'border-sky-300 bg-sky-50 text-sky-900' },
    succeeded: { label: 'Succeeded', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    partial: { label: 'Partial', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    failed: { label: 'Failed', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    blocked: { label: 'Blocked', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    cancelled: { label: 'Cancelled', symbol: '–', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

const reviewBadges: Record<Exclude<PolicyReviewState, 'current'>, BadgeSpec> = {
    due_soon: { label: 'Review due soon', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    expired: { label: 'Review expired', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
};

const circuitBadges: Record<CircuitState, BadgeSpec> = {
    closed: { label: 'Circuit closed', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    half_open: { label: 'Circuit half-open', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    open: { label: 'Circuit open', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
};

const lifecycleBadges: Record<LifecycleStatus, BadgeSpec> = {
    active: { label: 'Active', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    stale: { label: 'Stale', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    removed: { label: 'Removed', symbol: '✕', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

const materialityBadges: Record<ChangeMateriality, BadgeSpec> = {
    material: { label: 'Material', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    minor: { label: 'Minor', symbol: '·', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

const observationResultBadges: Record<ObservationResult, BadgeSpec> = {
    present: { label: 'Present', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    absent: { label: 'Absent', symbol: '–', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
    blocked: { label: 'Blocked', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    malformed: { label: 'Malformed', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    unavailable: { label: 'Unavailable', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
};

function Badge({ spec }: { spec: BadgeSpec }) {
    return (
        <span
            className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${spec.classes}`}
        >
            <span aria-hidden="true">{spec.symbol}</span>
            {spec.label}
        </span>
    );
}

/**
 * The state is always spelled out and prefixed with a symbol, so colour is never the only signal.
 */
export function HealthBadge({ state }: { state: SourceHealthState }) {
    return <Badge spec={healthBadges[state]} />;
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
