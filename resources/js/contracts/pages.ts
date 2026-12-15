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
    listings: string;
    presets: string;
    quarantine: string;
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

export type ListingCounts = {
    total: number;
    active: number;
    stale: number;
    removed: number;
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
    listingCounts: ListingCounts;
    urls: {
        show: string;
        enabled: string;
        run: string;
        resetCircuit: string;
        listings: string;
    presets: string;
        quarantine: string;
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
    listingCounts: ListingCounts;
    openQuarantineCount: number;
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

/**
 * Listings inspection & quarantine inbox props.
 */
export type LifecycleStatus = 'active' | 'stale' | 'removed';

export type WorkMode = 'remote' | 'hybrid' | 'onsite';

export type ChangeMateriality = 'material' | 'minor';

export type ObservationResult = 'present' | 'absent' | 'blocked' | 'malformed' | 'unavailable';

export type FilterOption = {
    value: string;
    label: string;
};

export type ListingSalary = {
    id: string;
    contractLabel: string | null;
    currency: string;
    period: string;
    taxBasis: string;
    isExplicit: boolean;
    formatted: string;
};

export type ListingSummaryRow = {
    id: string;
    sourceCode: string;
    sourceName: string;
    showSourceName: boolean;
    linkBackRequired: boolean;
    externalId: string;
    canonicalUrl: string | null;
    lifecycleStatus: LifecycleStatus;
    title: string;
    employerName: string | null;
    workMode: WorkMode | null;
    seniorityName: string | null;
    locations: string[];
    salaries: ListingSalary[];
    snapshotCount: number;
    firstSeenAt: string;
    lastSeenAt: string;
    missingRunCount: number;
    urls: {
        show: string;
        source: string | null;
    };
};

export type ListingsIndexPageProps = {
    filters: {
        source: string;
        status: string;
        q: string;
        work_mode: string;
        seniority: string;
        has_salary: string;
    };
    listings: {
        items: ListingSummaryRow[];
        page: number;
        perPage: number;
        previousUrl: string | null;
        nextUrl: string | null;
    };
    options: {
        sources: FilterOption[];
        seniorities: FilterOption[];
        statuses: FilterOption[];
        workModes: FilterOption[];
        salaryPresence: FilterOption[];
    };
};

export type SnapshotTermItem = {
    termId: string;
    code: string;
    displayName: string;
    relation: string;
    requirement: string;
    confidence: number;
};

export type SnapshotChangeItem = {
    id: string;
    fieldCode: string;
    oldValue: string;
    newValue: string;
    materiality: ChangeMateriality;
    detectedAt: string;
};

export type SnapshotHistoryEntry = {
    id: string;
    snapshotNumber: number;
    observedAt: string;
    validFrom: string;
    validTo: string | null;
    adapterVersion: string;
    parserVersion: string;
    normalizerVersion: string;
    dictionaryVersion: string;
    hashVersion: string;
    policyVersion: number;
    shortContentHash: string;
    title: string;
    isCurrent: boolean;
    changes: SnapshotChangeItem[];
};

export type ListingObservationItem = {
    id: string;
    runId: string;
    kind: string;
    result: ObservationResult;
    httpStatus: number | null;
    availabilitySignal: string | null;
    snapshotId: string | null;
    shortContentHash: string | null;
    observedAt: string;
};

export type ListingStatusEventItem = {
    id: string;
    fromStatus: LifecycleStatus | null;
    toStatus: LifecycleStatus;
    reasonCode: string;
    runId: string | null;
    occurredAt: string;
};

export type ListingDetailPageProps = {
    listing: {
        id: string;
        externalId: string;
        canonicalUrl: string | null;
        rawUrl: string;
        lifecycleStatus: LifecycleStatus;
        missingRunCount: number;
        firstSeenAt: string;
        lastSeenAt: string;
        lastCheckedAt: string | null;
        lastDetailFetchedAt: string | null;
        publishedAt: string | null;
        expiresAt: string | null;
        removedAt: string | null;
        reactivatedAt: string | null;
        source: {
            code: string;
            name: string;
            showSourceName: boolean;
            linkBackRequired: boolean;
            urls: {
                show: string;
                listings: string;
    presets: string;
            };
        };
        employer: {
            id: string;
            canonicalName: string;
            domain: string | null;
            country: string | null;
            isAgency: boolean | null;
        } | null;
        currentSnapshot: {
            id: string;
            snapshotNumber: number;
            observedAt: string;
            validFrom: string;
            validTo: string | null;
            title: string;
            normalizedTitle: string;
            description: string | null;
            roleName: string | null;
            seniorityName: string | null;
            workMode: WorkMode | null;
            officeFrequency: string | null;
            locations: string[];
            languages: string[];
            warnings: string[];
            adapterVersion: string;
            parserVersion: string;
            normalizerVersion: string;
            dictionaryVersion: string;
            hashVersion: string;
            policyVersion: number;
            contentHash: string;
            shortContentHash: string;
            salaryRanges: ListingSalary[];
            termsByRelation: Record<string, SnapshotTermItem[]>;
        } | null;
        snapshots: SnapshotHistoryEntry[];
        observations: ListingObservationItem[];
        statusEvents: ListingStatusEventItem[];
    };
};

export type QuarantineRecordItem = {
    id: string;
    sourceCode: string;
    sourceName: string;
    runId: string;
    externalId: string | null;
    url: string | null;
    stage: string;
    failureCategory: string;
    reasonCode: string;
    message: string;
    context: Record<string, string>;
    occurrences: number;
    firstSeenAt: string;
    lastSeenAt: string;
    urls: {
        source: string | null;
        discard: string;
    };
};

export type QuarantineIndexPageProps = {
    selectedSource: string;
    totalOpen: number;
    sources: {
        code: string;
        name: string;
        openCount: number;
    }[];
    records: {
        items: QuarantineRecordItem[];
        page: number;
        perPage: number;
        previousUrl: string | null;
        nextUrl: string | null;
    };
};

/**
 * Presets (App\Modules\Matching\Presentation\Http\PresetPresenter). Times are UTC ISO 8601 strings.
 */
export type PresetListItem = {
    id: string;
    name: string;
    description: string | null;
    enabled: boolean;
    priority: number;
    templateCode: string | null;
    activeVersion: {
        id: string;
        version: number;
        activatedAt: string | null;
    } | null;
    versionCount: number;
    matchCount: number;
    urls: { show: string };
};

export type PresetsIndexPageProps = {
    presets: PresetListItem[];
    urls: { create: string };
};

export type PresetVersionSummary = {
    name: string;
    roles: string[];
    requiredSkills: string[];
    workModes: string[];
    eligibilityThreshold: number;
    notificationThreshold: number;
};

export type PresetVersionItem = {
    id: string;
    version: number;
    shortHash: string;
    createdAt: string;
    activatedAt: string | null;
    isActive: boolean;
    /** True when activating this version would move the preset back to an older one. */
    isRollback: boolean;
    summary: PresetVersionSummary;
    configurationJson: string;
    urls: { preview: string; activate: string; edit: string };
};

export type PresetShowPageProps = {
    preset: {
        id: string;
        name: string;
        description: string | null;
        enabled: boolean;
        priority: number;
        matchCount: number;
    };
    activeVersionId: string | null;
    versions: PresetVersionItem[];
    urls: { index: string; newVersion: string };
};

export type PresetEditorPageProps = {
    mode: 'create' | 'version';
    preset: { id: string; name: string } | null;
    baseVersion: number | null;
    /** The configuration as pretty-printed JSON text. */
    configuration: string;
    defaults: { priority: number; description: string };
    urls: { submit: string; preview: string; cancel: string };
};

export type ReasonSeverity = 'hard_failure' | 'penalty' | 'match' | 'note';

export type PreviewReason = {
    code: string;
    label: string;
    severity: ReasonSeverity;
    component: string | null;
    evidence: { key: string; value: string }[];
};

export type PreviewSampleItem = {
    listingId: string;
    listingUrl: string;
    title: string;
    employerName: string | null;
    sourceCode: string;
    firstSeenAt: string;
    score: number;
    eligible: boolean;
    components: { component: string; points: number; maxPoints: number }[];
    reasons: PreviewReason[];
};

/**
 * The JSON answer of a preview request: what a configuration would do to the stored listings, with nothing saved.
 */
export type PresetPreviewResult = {
    evaluatedAt: string;
    evaluatedCount: number;
    eligibleCount: number;
    excludedCount: number;
    alertEligibleCount: number;
    alertsLastSevenDays: number;
    eligibilityThreshold: number;
    notificationThreshold: number;
    warnings: string[];
    exclusions: { code: string; label: string; count: number }[];
    included: PreviewSampleItem[];
    excluded: PreviewSampleItem[];
};
