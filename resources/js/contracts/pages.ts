/**
 * Props shared with every Inertia page by App\Http\Middleware\HandleInertiaRequests.
 */
export type AuthUser = {
    id: string;
    name: string;
    email: string;
    /** IANA timezone name of the owner, used to show times. */
    timezone: string;
};

export type FlashMessages = {
    success: string | null;
    error: string | null;
};

/**
 * Paths of the main navigation, built by the server from named routes.
 */
export type SharedUrls = {
    dashboard: string;
    sources: string;
    logout: string;
    /** Where the login form posts its credentials. */
    login: string;
};

export type SharedProps = {
    appName: string;
    urls: SharedUrls;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
};

/**
 * Operations: source health (App\Modules\Operations\Presentation\Http\SourceHealthPresenter).
 * Every time is a UTC ISO 8601 string. Every judgement is made on the server.
 */
export type SourceHealthState = 'healthy' | 'degraded' | 'blocked' | 'disabled' | 'never_run';

export type PolicyReviewState = 'current' | 'due_soon' | 'expired';

export type RunStatus = 'queued' | 'running' | 'succeeded' | 'failed' | 'blocked' | 'cancelled' | 'partial';

export type RunTrigger = 'scheduled' | 'manual';

export type HealthCounts = {
    total: number;
    healthy: number;
    degraded: number;
    blocked: number;
    disabled: number;
    neverRun: number;
};

export type RunCounts = {
    requests: number;
    discovered: number;
    created: number;
    changed: number;
    unchanged: number;
    missing: number;
    errors: number;
};

export type IngestionRun = {
    id: string;
    status: RunStatus;
    trigger: RunTrigger;
    inProgress: boolean;
    adapterVersion: string | null;
    correlationId: string;
    createdAt: string;
    startedAt: string | null;
    finishedAt: string | null;
    counts: RunCounts;
};

export type SourceAction = {
    allowed: boolean;
    /** Why the action is unavailable; null when it is allowed. */
    reason: string | null;
};

export type PollingWindowState = {
    /** For example "Mon-Fri 08:00-18:00 Europe/Warsaw". */
    description: string;
    open: boolean;
    /** UTC instant at which the window opens next; null while it is open. */
    nextOpeningAt: string | null;
};

export type CircuitState = 'closed' | 'open' | 'half_open';

export type CircuitStatus = {
    state: CircuitState;
    reason: string | null;
    openedAt: string | null;
    cooldownEndsAt: string | null;
    manualResetRequired: boolean;
    resetAllowed: boolean;
};

export type AdapterHealthMetrics = {
    recentRunsTotal: number;
    recentRunsSucceeded: number;
    recentParseFailures: number;
    openQuarantineCount: number;
    lastCompleteRunAt: string | null;
};

export type SourceRow = {
    code: string;
    name: string;
    baseUrl: string;
    enabled: boolean;
    state: SourceHealthState;
    stateReason: string;
    policy: {
        status: string;
        version: number;
        reviewState: PolicyReviewState;
        nextReviewAt: string | null;
    } | null;
    lastAttemptedRun: IngestionRun | null;
    lastSucceededAt: string | null;
    incidentOpen: boolean;
    enable: SourceAction;
    run: SourceAction;
    /** Null when the source may be polled at any time. */
    pollingWindow: PollingWindowState | null;
    circuit: CircuitStatus | null;
    metrics: AdapterHealthMetrics | null;
    urls: {
        show: string;
        enabled: string;
        run: string;
        resetCircuit: string;
    };
};

export type SourcePolicy = {
    version: number;
    status: string;
    acquisitionMethod: string;
    automatedAccessAllowed: boolean;
    storeRawBodyAllowed: boolean;
    storeDescriptionAllowed: boolean;
    thirdPartyAiAllowed: boolean;
    requestsPerMinute: number;
    maxConcurrency: number;
    /** Null when the source may be polled at any time. */
    pollingWindow: string | null;
    allowedHosts: string[];
    allowedPaths: string[];
    forbiddenPaths: string[];
    linkBackRequired: boolean;
    showSourceName: boolean;
    effectiveFrom: string;
    robotsReviewedAt: string | null;
    termsReviewedAt: string | null;
    nextReviewAt: string | null;
    reviewer: string | null;
    decisionNotes: string | null;
};

export type RunError = {
    runId: string;
    failureCategory: string;
    code: string;
    message: string;
    retryable: boolean;
    listingReference: string | null;
    occurredAt: string;
};

export type RunPage = {
    items: IngestionRun[];
    perPage: number;
    firstUrl: string;
    previousUrl: string | null;
    nextUrl: string | null;
};

/**
 * Props specific to each page component, keyed by the Inertia component name.
 * Pages without page-specific props use an empty object.
 */
export type LoginPageProps = Record<string, never>;

export type DashboardPageProps = {
    counts: HealthCounts;
};

export type SourcesIndexPageProps = {
    counts: HealthCounts;
    sources: SourceRow[];
};

export type SourcesShowPageProps = {
    source: SourceRow;
    policy: SourcePolicy | null;
    runs: RunPage;
    recentErrors: RunError[];
};
