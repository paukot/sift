import type { CircuitState, PolicyReviewState, RunStatus, SourceHealthState } from '@/contracts/pages';

/**
 * What each label on Sources health means. Sources health, a source's page and the dashboard all read these, so a badge
 * explains itself the same way everywhere, and the legend above the table lists the same words.
 */
export type LabelMeaning = { label: string; meaning: string };

/** "Label: meaning", the text of a badge's tooltip. */
export function explain({ label, meaning }: LabelMeaning): string {
    return `${label}: ${meaning}`;
}

/** Keyed by the server's policy status (App\Modules\Sources\Domain\SourcePolicyStatus). */
export const policyStatusMeanings: Record<string, LabelMeaning> = {
    APPROVED: {
        label: 'APPROVED',
        meaning: 'Sift may collect from this board within your rate and collection window.',
    },
    RESTRICTED: {
        label: 'RESTRICTED',
        meaning: 'An older policy that allowed only some pages and fields. Every board is approved now.',
    },
    UNREVIEWED: {
        label: 'UNREVIEWED',
        meaning: 'Not cleared for collection, so no request is sent.',
    },
    REVIEWING: {
        label: 'REVIEWING',
        meaning: 'Under review; no request is sent until it ends.',
    },
    SUSPENDED: {
        label: 'SUSPENDED',
        meaning: 'Collection is paused by policy; no request is sent.',
    },
    REVOKED: {
        label: 'REVOKED',
        meaning: 'Access was withdrawn for good and stored pages were purged.',
    },
};

export function policyStatusMeaning(status: string): LabelMeaning {
    return (
        policyStatusMeanings[status] ?? {
            label: status,
            meaning: 'A policy status Sift does not describe.',
        }
    );
}

export const policyVersionMeaning: LabelMeaning = {
    label: 'vN',
    meaning: "Policy version N. It goes up every time you change this board's collection window, rate or kept pages in Settings.",
};

export function policyVersionText(version: number): string {
    return `Policy version ${version}. It goes up every time you change this board's collection window, rate or kept pages in Settings.`;
}

export const healthMeanings: Record<SourceHealthState, LabelMeaning> = {
    healthy: {
        label: 'Healthy',
        meaning: 'The last run succeeded recently enough for this board.',
    },
    degraded: {
        label: 'Degraded',
        meaning: 'Runs work only in part, or the last success is getting old.',
    },
    blocked: {
        label: 'Blocked',
        meaning:
            'Paused after failures or a refusal, and tried again by itself when the pause ends. Or the policy forbids the board, which lasts until you change it.',
    },
    disabled: {
        label: 'Disabled',
        meaning: 'The kill switch is off, so the board is never contacted.',
    },
    never_run: {
        label: 'Never run',
        meaning: 'Enabled, but no run has happened yet.',
    },
};

export const circuitMeanings: Record<CircuitState, LabelMeaning> = {
    closed: { label: 'Circuit closed', meaning: 'Requests flow normally.' },
    half_open: {
        label: 'Circuit half-open',
        meaning: 'After a pause, one careful run checks whether the board works again.',
    },
    open: {
        label: 'Circuit open',
        meaning: 'Failures or a refusal paused this board. When the pause ends one run tries again; each failed try doubles the pause, up to a day.',
    },
};

export const runStatusMeanings: Record<RunStatus, LabelMeaning> = {
    queued: {
        label: 'Queued',
        meaning: 'Waiting for a worker to start the run.',
    },
    running: { label: 'Running', meaning: 'Collecting right now.' },
    succeeded: {
        label: 'Succeeded',
        meaning: 'Finished and saw everything it asked for.',
    },
    partial: {
        label: 'Partial',
        meaning: 'Finished, but some pages or listings failed.',
    },
    failed: {
        label: 'Failed',
        meaning: 'Broke off with an error; nothing was marked as removed.',
    },
    blocked: {
        label: 'Blocked',
        meaning: 'The board refused access or the policy stopped the run. The board is tried again by itself after a pause.',
    },
    cancelled: {
        label: 'Cancelled',
        meaning: 'Stopped before it sent a request.',
    },
};

export const reviewMeanings: Record<Exclude<PolicyReviewState, 'current'>, LabelMeaning> = {
    due_soon: {
        label: 'Review due soon',
        meaning: 'The recorded review date is near. Reviews no longer stop collection.',
    },
    expired: {
        label: 'Review expired',
        meaning: 'The recorded review date has passed, so the gate stops this board until a new policy version is published.',
    },
};

export const pollingWindowMeanings = {
    open: {
        label: 'Open now',
        meaning: 'The collection window allows requests at this moment.',
    },
    closed: {
        label: 'Closed',
        meaning: 'Outside the collection window, so scheduled runs wait. "Run now" still works.',
    },
    anyTime: {
        label: 'Any time',
        meaning: 'No collection window, so the board may be asked day or night.',
    },
} satisfies Record<string, LabelMeaning>;

/** The legend above the Sources health table, in the order the columns read. */
export const sourcesLegend: { title: string; entries: LabelMeaning[] }[] = [
    { title: 'Health', entries: Object.values(healthMeanings) },
    {
        title: 'Collection window',
        entries: Object.values(pollingWindowMeanings),
    },
    { title: 'Circuit breaker', entries: Object.values(circuitMeanings) },
    {
        title: 'Policy',
        entries: [policyStatusMeanings.APPROVED, policyVersionMeaning],
    },
    { title: 'Last run', entries: Object.values(runStatusMeanings) },
];
