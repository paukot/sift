/**
 * Props shared with every Inertia page by App\Http\Middleware\HandleInertiaRequests.
 */
export type AuthUser = {
    id: string;
    name: string;
    email: string;
    /** IANA timezone name of the user, used to show times. */
    timezone: string;
    /** Whether this account also operates the sources and global settings. */
    isAdmin: boolean;
};

/** The vacancies whose last move can be taken back. */
export type UndoOffer = { url: string; clusters: string[] };

export type FlashMessages = {
    success: string | null;
    error: string | null;
    /** What Undo takes back: the move the success message reports. Null when it cannot be taken back. */
    undo: UndoOffer | null;
};

/**
 * Paths of the main navigation, built by the server from named routes.
 */
/** The main navigation. Its key is `nav`, not `urls`, because pages keep their own `urls` and a page prop replaces a shared prop of the same name. */
export type SharedNav = {
    dashboard: string;
    sources: string;
    feed: string;
    applications: string;
    /** The user's CV versions and saved answers. */
    applicationKit: string;
    analytics: string;
    duplicates: string;
    listings: string;
    presets: string;
    notifications: string;
    summaries: string;
    quarantine: string;
    settings: string;
    logout: string;
    /** Where the login form posts its credentials. */
    login: string;
    /** The blocked companies page; a block is posted to the same address. */
    blockedCompanies: string;
    /** The admin's accounts page. */
    people: string;
    account: string;
};

export type NamedCv = { id: string; name: string };

export type SavedAnswer = { id: string; label: string; body: string };

/** The CVs offered for new applications, the last one used, and the answers to copy (ApplicationKit::toArray). */
export type SharedKit = {
    cvs: NamedCv[];
    defaultCvId: string | null;
    answers: SavedAnswer[];
};

export type SharedProps = {
    appName: string;
    nav: SharedNav;
    auth: {
        user: AuthUser | null;
    };
    /** What the signed-in user applies with; null for a visitor and on pages that do not use it. */
    kit: SharedKit | null;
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
    failureStreak: number;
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
    /** `availableAt` is set while the pause after the last "Run now" lasts. */
    run: SourceAction & { availableAt: string | null };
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

/**
 * The paging of a list (App\Shared\Presentation\Pagination). A numbered list knows its total and its pages; a cursor
 * list only knows where the next and previous pages start, so its total, range and page links are null or empty.
 */
export type PageLink = { type: 'page'; page: number; url: string; current: boolean } | { type: 'gap' };

export type Pagination = {
    perPage: number;
    /** Each rows-per-page choice and the address that applies it from the first page. */
    sizes: { value: number; url: string }[];
    /** The rows on this page. */
    count: number;
    total: number | null;
    from: number | null;
    to: number | null;
    page: number | null;
    lastPage: number | null;
    links: PageLink[];
    firstUrl: string | null;
    previousUrl: string | null;
    nextUrl: string | null;
    lastUrl: string | null;
};

export type RunPage = {
    items: IngestionRun[];
    pagination: Pagination;
};

/**
 * Props specific to each page component, keyed by the Inertia component name.
 * Pages without page-specific props use an empty object.
 */
export type LoginPageProps = Record<string, never>;

export type MyFollowUp = {
    id: string;
    title: string;
    company: string | null;
    dueOn: string;
    isOverdue: boolean;
    nextAction: string | null;
    /** The day a postponed follow-up moves to. */
    laterOn: string;
    canBeRejected: boolean;
    url: string;
    urls: { followUp: string; status: string };
};

/** The user's own search (App\Modules\Operations\Presentation\Http\MySearchPresenter). Dates are YYYY-MM-DD. */
export type MySearch = {
    followUps: MyFollowUp[];
    stages: { stage: string; label: string; count: number; url: string }[];
    newMatches: {
        /** False until the feed has been opened once. */
        hasVisited: boolean;
        count: number;
        best: { title: string; company: string | null; score: number; url: string }[];
        url: string;
    };
};

/** The source and listing figures are sent to the admin only. */
export type DashboardPageProps = {
    mySearch: MySearch;
    counts?: HealthCounts;
    listingCounts?: ListingCounts;
    openQuarantineCount?: number;
    /** True when blocked companies' listings are left out of the listing counts. */
    hidesBlocked?: boolean;
};

export type AccountPageProps = {
    account: { name: string; email: string; timezone: string; /** Null when follow-ups are not set automatically. */ followUpDays: number | null };
    timezones: string[];
    urls: { update: string; password: string };
};

export type PersonRow = {
    id: string;
    name: string;
    email: string;
    isAdmin: boolean;
    isDeactivated: boolean;
    /** Null for the admin and for deactivated accounts, which cannot be changed here. */
    urls: { password: string; destroy: string } | null;
};

export type PeoplePageProps = {
    people: PersonRow[];
    /** A generated password, shown once after creating or resetting an account. */
    oneTimePassword: { email: string; password: string } | null;
    urls: { store: string };
};

export type SourcesIndexPageProps = {
    counts: HealthCounts;
    sources: SourceRow[];
    urls: { runAll: string };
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

/** A gap or guess in a listing's data (App\Modules\Operations\Presentation\Http\ListingWarningPresenter). */
export type ListingWarning = {
    code: string;
    title: string;
    meaning: string;
    /** What exactly was missing or not recognised, such as the board's label or the place name. */
    details: string[];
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
    employerId: string | null;
    /** The viewer's best match score; null when no preset of theirs matches. */
    score: number | null;
    /** Whether the viewer has already applied to this listing's vacancy. */
    isApplied: boolean;
    /** Null unless the user has blocked the employer. */
    block: EmployerBlock | null;
    workMode: WorkMode | null;
    seniorityName: string | null;
    locations: string[];
    salaries: ListingSalary[];
    snapshotCount: number;
    /** Publication time, null when the board reports none. */
    publishedAt: string | null;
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
        show_blocked: string;
        min_score: string;
    };
    sort: SortState;
    listings: {
        items: ListingSummaryRow[];
        pagination: Pagination;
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
    tracking: ApplicationTracking;
    listing: {
        id: string;
        /** The viewer's best match score; null when no preset of theirs matches. */
        score: number | null;
        /** Whether the viewer has already applied to this listing's vacancy. */
        isApplied: boolean;
        /** The vacancy of this listing as an application, when it has one. */
        application: VacancyCandidate | null;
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
            };
        };
        employer: {
            id: string;
            canonicalName: string;
            domain: string | null;
            country: string | null;
            isAgency: boolean | null;
            block: EmployerBlock | null;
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
            /** Every level the listing is open to, lowest first. */
            seniorityNames: string[];
            workMode: WorkMode | null;
            /** Every work mode offered, most remote first. */
            workModes: WorkMode[];
            officeFrequency: string | null;
            locations: string[];
            languages: string[];
            warnings: ListingWarning[];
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
        pagination: Pagination;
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
    archivedAt: string | null;
    urls: { show: string } & PresetActionUrls;
};

export type PresetActionUrls = { edit: string; enabled: string; duplicate: string; archive: string };

export type PresetsIndexPageProps = {
    presets: PresetListItem[];
    showArchived: boolean;
    archivedCount: number;
    urls: { create: string; index: string };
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
        archivedAt: string | null;
    };
    activeVersionId: string | null;
    versions: PresetVersionItem[];
    urls: { index: string; newVersion: string; export: string } & PresetActionUrls;
};

export type PresetEditorPageProps = {
    mode: 'create' | 'version';
    preset: { id: string; name: string } | null;
    baseVersion: number | null;
    /** The configuration as pretty-printed JSON text. */
    configuration: string;
    /** The name of a skill the form was opened to add, which the configuration then already has. */
    addedSkill: string | null;
    defaults: { priority: number; description: string };
    options: PresetFormOptions;
    urls: { submit: string; preview: string; cancel: string; terms: Record<PresetTermType, string> };
};

export type PresetTermType = 'technology' | 'role' | 'seniority' | 'contract';

export type PresetTerm = { code: string; label: string };

/** The closed sets the preset form offers, taken from the definitions the server validates against. */
export type PresetFormOptions = {
    workModes: string[];
    agencyPolicies: string[];
    unknownPolicies: string[];
    unknownFields: string[];
    salaryPeriods: string[];
    taxBases: string[];
    salaryConversions: string[];
    weightComponents: { key: string; defaultWeight: number }[];
    sources: { code: string; name: string }[];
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

/**
 * Feed (App\Modules\Matching\Presentation\Http\FeedPresenter). Times are UTC ISO 8601 strings.
 */
export type FeedOption = { value: string; label: string };

/** One board a vacancy is listed on, as a choice for where the user applied. */
export type ApplicationSource = {
    listingId: string;
    sourceName: string;
    isLive: boolean;
};

export type FeedQuickMove = 'saved' | 'shortlisted' | 'applied' | 'dismissed';

/** One more posting of a job the feed shows as a single row. */
export type FeedPosting = {
    clusterId: string;
    cities: string[];
    workMode: WorkMode | null;
    publishedAt: string | null;
    firstSeenAt: string;
    workflowStatus: string;
    score: number;
    url: string;
};

export type FeedRow = {
    clusterId: string;
    title: string;
    employerName: string | null;
    employerId: string | null;
    block: EmployerBlock | null;
    score: number;
    presetName: string;
    isClosed: boolean;
    workflowStatus: string;
    workMode: WorkMode | null;
    /** Every work mode offered, most remote first. */
    workModes: WorkMode[];
    /** Every level the vacancy is open to, by name ("Mid, Senior"). */
    seniority: string | null;
    sourceCount: number;
    sources: string[];
    /** The top of the published range with currency and period, or null when no salary is published. */
    salary: string | null;
    technologies: string[];
    publishedAt: string | null;
    firstSeenAt: string;
    materialChangeAt: string | null;
    /** First seen, or materially changed, since the visit before this one. */
    isNew: boolean;
    isChanged: boolean;
    /** When the last listing of the vacancy expires, or null when no board says. */
    openUntil: string | null;
    isExpired: boolean;
    /** The other matching postings of the same job by the same company, best first. */
    postings: FeedPosting[];
    /** The day (YYYY-MM-DD) the user applied to another posting of the same job. */
    appliedToSibling: string | null;
    /** The quick moves allowed from the current status. */
    moves: FeedQuickMove[];
    boards: ApplicationSource[];
    representativeListingId: string;
    /** When and through which board the user applied, once they have. */
    applied: { on: string; via: string | null } | null;
    /** Whether the user has applied to the vacancy: it is in an application stage or has an application date. */
    isApplied: boolean;
    /** The representative listing on its board, while it is still listed. */
    board: { url: string; name: string } | null;
    urls: { show: string; status: string; employer: string | null };
};

export type FeedFilters = {
    preset: string;
    minScore: string;
    status: string[];
    source: string;
    workMode: string[];
    seniority: string[];
    salary: string;
    q: string;
    closed: boolean;
    expired: boolean;
    showBlocked: boolean;
    technology: string[];
    city: string[];
    contract: string[];
    employer: string;
    employerName: string | null;
    onlyNew: boolean;
    onlyChanged: boolean;
    /** How the feed is ordered: 'score' (best match first) or 'newest'. */
    sort: string;
};

export type FeedIndexPageProps = {
    filters: FeedFilters;
    options: {
        presets: FeedOption[];
        sources: FeedOption[];
        seniorities: FeedOption[];
        technologies: FeedOption[];
        cities: FeedOption[];
        contractTypes: FeedOption[];
        statuses: FeedOption[];
        workModes: FeedOption[];
        salaryPresence: FeedOption[];
        sorts: FeedOption[];
    };
    items: FeedRow[];
    /** The server's date as YYYY-MM-DD, the latest an application can be dated. */
    today: string;
    pagination: Pagination;
    urls: { feed: string; withoutEmployer: string; bulk: string; exportCsv: string; exportJson: string };
    /** The vacancy the URL opens in the reading pane. */
    reading: ReadingVacancy | null;
};

/**
 * Applications (App\Modules\Workflow\Presentation\Http\ApplicationPresenter). Dates are YYYY-MM-DD.
 */
export type ApplicationRow = {
    kind: 'sift' | 'manual';
    id: string;
    title: string;
    company: string | null;
    /** Where a hand-entered vacancy can be read. */
    externalUrl: string | null;
    appliedOn: string | null;
    stage: string;
    followUpOn: string | null;
    /** The follow-up date has passed while the application is still open. */
    followUpOverdue: boolean;
    /** Days since the last news; null once the application is closed. */
    quietDays: number | null;
    nextAction: string | null;
    /** The board applied through, or what the user typed. */
    channel: string | null;
    note: string | null;
    /** The CV it was sent with. */
    cv: NamedCv | null;
    /** The other stages this application can be moved to. */
    moves: string[];
    urls: {
        show: string | null;
        stage: string;
        update: string | null;
        destroy: string | null;
        /** Where a vacancy of Sift saves its follow-up and takes notes. */
        followUp: string | null;
        cv: string | null;
        notes: string | null;
    };
};

/** How the applications sent with one CV went. */
export type CvResult = {
    id: string;
    name: string;
    sent: number;
    /** Any answer from the company, a rejection included. */
    replies: number;
    interviews: number;
};

/** What the form that adds a listing's vacancy to the applications needs. */
export type ApplicationTracking = { today: string; stages: FeedOption[]; followUpDays: number | null; trackUrl: string };

/** A fetched vacancy found while adding an application. */
export type VacancyCandidate = {
    clusterId: string;
    title: string;
    company: string | null;
    status: string;
    boards: ApplicationSource[];
    isTrackable: boolean;
    /** Why it cannot be marked as applied to. */
    reason: string | null;
};

export type ApplicationsIndexPageProps = {
    filters: { stage: string; kind: string };
    sort: SortState;
    stages: FeedOption[];
    rows: ApplicationRow[];
    pagination: Pagination;
    /** A feed vacancy that looks like the one being typed. */
    lookalike: { title: string; company: string; url: string } | null;
    /** Fetched vacancies matching the search text, whether or not they are in the feed. */
    candidates: VacancyCandidate[];
    today: string;
    /** Days after applying a follow-up is suggested for; null when that is off. */
    followUpDays: number | null;
    /** Only the CVs that were sent, the most sent first. */
    cvResults: CvResult[];
    urls: { index: string; store: string; track: string };
};

/**
 * CV versions and saved answers (App\Modules\Workflow\Presentation\Http\Controllers\ApplicationKitController).
 */
export type KitCv = {
    id: string;
    name: string;
    note: string | null;
    fileName: string | null;
    fileSize: number | null;
    lastUsedAt: string | null;
    /** Kept on the applications it was sent with, no longer offered for new ones. */
    isRetired: boolean;
    /** How many applications name it. */
    sent: number;
    urls: { update: string; destroy: string; offer: string; file: string | null };
};

export type KitAnswer = SavedAnswer & { urls: { update: string; destroy: string } };

export type ApplicationKitPageProps = {
    cvs: KitCv[];
    answers: KitAnswer[];
    urls: { storeCv: string; storeAnswer: string; applications: string };
};

/**
 * Cluster detail and match explanation (App\Modules\Matching\Presentation\Http\ClusterPresenter).
 */
export type ClusterSalary = {
    contractLabel: string | null;
    formatted: string;
    isExplicit: boolean;
    /** Every reason to doubt the figure or to refuse to compare it, in plain words. */
    notes: string[];
};

export type AiEvidence = {
    id: string;
    /** The input line that was cited, or null when the listing text has changed since. */
    line: string | null;
};

export type AiSummaryDetail = {
    text: string;
    confidence: 'low' | 'medium' | 'high';
    provider: string;
    model: string;
    promptVersion: string;
    generatedAt: string;
    sections: { title: string; items: { text: string; evidence: AiEvidence[] }[] }[];
    concerns: string[];
    questions: string[];
    unsupported: string[];
};

export type ListingAi = {
    state: 'ready' | 'pending' | 'failed' | 'available' | 'blocked' | 'excerpt';
    message: string | null;
    /** Start of the source's description, shown while Gemini is not set up. */
    excerpt: string | null;
    generateUrl: string | null;
    summary: AiSummaryDetail | null;
};

/** AI summaries settings (App\Modules\Summaries\Presentation\Http\AiSettingsPresenter). */
export type AiSettingsPageProps = {
    enabled: boolean;
    provider: { name: string; model: string; promptVersion: string; configured: boolean; fake: boolean };
    usage: {
        requests: number;
        requestsLimit: number;
        inputTokens: number;
        inputTokensLimit: number;
        outputTokens: number;
        costUsd: string;
        costLimitUsd: string;
        priced: boolean;
    };
    sources: { code: string; name: string; refusal: string | null }[];
    jobs: { state: string; count: number }[];
    urls: { update: string };
};

export type ClusterMember = {
    /** Null while AI is switched off, or without Gemini when there is no description to show. */
    ai: ListingAi | null;
    listingId: string;
    isRepresentative: boolean;
    isLive: boolean;
    lifecycleStatus: LifecycleStatus;
    sourceCode: string;
    sourceName: string;
    /** The link to the original listing; null for a listing that is no longer live or has no http(s) address. */
    externalUrl: string | null;
    title: string | null;
    employerName: string | null;
    employerIsAgency: boolean | null;
    roleName: string | null;
    seniorityName: string | null;
    workMode: WorkMode | null;
    officeFrequency: string | null;
    locations: string[];
    languages: string[];
    publishedAt: string | null;
    firstSeenAt: string;
    lastSeenAt: string;
    snapshotNumber: number | null;
    snapshotCount: number;
    /** Plain text from the source, to be shown as text and never as HTML. */
    description: string | null;
    salaries: ClusterSalary[];
    skills: { name: string; requirement: string }[];
    decisionType: string;
    ruleVersion: string;
    similarityScore: number | null;
    /** `strong_identity` when the listing was merged on employer and title rather than on score. */
    matchKind: string | null;
    urls: { listing: string };
};

export type ExplanationEvaluation = {
    id: string;
    listingId: string;
    sourceName: string;
    isRepresentative: boolean;
    /** True for the evaluation that put the cluster in the feed. */
    decidedFeed: boolean;
    eligible: boolean;
    score: number;
    evaluatedAt: string;
    matcherVersion: string;
    rankingVersion: string;
    dictionaryVersion: string;
    components: { component: string; label: string; points: number; maxPoints: number }[];
    adjustments: { code: string; label: string; points: number }[];
    componentPoints: number;
    adjustmentPoints: number;
    reasons: PreviewReason[];
};

export type ExplanationStatus = 'selected' | 'excluded' | 'not_evaluated' | 'no_active_version';

export type PresetExplanationItem = {
    presetId: string;
    presetName: string;
    priority: number;
    enabled: boolean;
    versionNumber: number | null;
    eligibilityThreshold: number | null;
    notificationThreshold: number | null;
    status: ExplanationStatus;
    evaluations: ExplanationEvaluation[];
    urls: { preset: string };
};

/** The required skills of a vacancy, split by whether the preset that selected it names them. */
export type SkillFit = { presetName: string; known: string[]; missing: string[] };

export type CompanyApplication = { title: string; on: string | null; status: string; url: string | null };

/** What Sift knows about the company behind a vacancy, apart from that vacancy. */
export type CompanyActivity = {
    openCount: number;
    openVacancies: { title: string; cities: string[]; postedAt: string; score: number | null; url: string }[];
    timesPosted: number;
    firstPostedAt: string | null;
    applications: CompanyApplication[];
};

/** The user's own copy of an ad they applied to. */
export type KeptAd = {
    sourceName: string;
    externalUrl: string | null;
    title: string;
    company: string | null;
    workMode: string | null;
    locations: string[];
    salaries: ClusterSalary[];
    skills: { name: string; requirement: string }[];
    description: string | null;
    keptAt: string;
};

export type ClusterShowPageProps = {
    cluster: {
        id: string;
        title: string;
        employerName: string | null;
        employerId: string | null;
        block: EmployerBlock | null;
        isClosed: boolean;
        firstSeenAt: string;
        lastActiveAt: string;
        openUntil: string | null;
        isExpired: boolean;
    };
    /** Null when no evaluation of the vacancy compared its stack. */
    skillFit: SkillFit | null;
    /** Null when the vacancy names no employer. */
    company: CompanyActivity | null;
    /** Null when no preset of the user selects this cluster, so it is not in the feed. */
    feed: {
        score: number;
        presetId: string;
        presetName: string;
        workflowStatus: string;
        bestEvaluationId: string;
    } | null;
    members: ClusterMember[];
    explanations: PresetExplanationItem[];
    workflow: ClusterWorkflow;
    /** Null until the user applies. */
    keptAd: KeptAd | null;
    urls: { show: string; feed: string; split: string } & WorkflowUrls;
};

/** A vacancy in the feed's reading pane. */
export type ReadingVacancy = Omit<ClusterShowPageProps, 'explanations' | 'keptAd'>;

/**
 * The private workflow of one vacancy (App\Modules\Workflow\Application\Data\JobWorkflowView::toArray).
 */
export type WorkflowMove = {
    status: string;
    label: string;
};

export type WorkflowEvent = {
    id: string;
    from: string;
    fromLabel: string;
    to: string;
    toLabel: string;
    origin: 'manual' | 'bulk' | 'restore' | 'merge';
    reason: string | null;
    occurredAt: string;
};

export type WorkflowNote = {
    id: string;
    body: string;
    createdAt: string;
};

export type WorkflowTag = {
    id: string;
    name: string;
};

export type ClusterWorkflow = {
    status: string;
    statusLabel: string;
    /** False for a vacancy the user has not done anything with: it reads as new and stores nothing. */
    isTouched: boolean;
    /** Whether the user has applied to the vacancy, even if it has since moved to a holding state. */
    isApplied: boolean;
    savedAt: string | null;
    appliedAt: string | null;
    dismissedAt: string | null;
    archivedAt: string | null;
    appliedListingId: string | null;
    /** A Y-m-d date, not an instant. */
    followUpOn: string | null;
    nextAction: string | null;
    /** The CV the application was sent with. */
    cv: NamedCv | null;
    /** The statuses the rules allow from here; empty for a dismissed or archived vacancy. */
    moves: WorkflowMove[];
    /** What a restore would return the vacancy to; null unless it is dismissed or archived. */
    restoreTo: WorkflowMove | null;
    /** Newest first. */
    events: WorkflowEvent[];
    /** Newest first. */
    notes: WorkflowNote[];
    tags: WorkflowTag[];
    /** Every tag name the user has, for suggestions. */
    knownTags: string[];
};

export type WorkflowUrls = {
    status: string;
    restore: string;
    followUp: string;
    cv: string;
    /** Collection URL: notes are added by POST and removed with DELETE on `${notes}/${id}`. */
    notes: string;
    /** Collection URL: tags are added by POST and removed with DELETE on `${tags}/${id}`. */
    tags: string;
};

/**
 * Deduplication review queue & comparison (App\Modules\Deduplication\Presentation\Http\DuplicatesPresenter).
 */
export type DuplicateSide = {
    listingId: string;
    clusterId: string | null;
    title: string;
    employerName: string | null;
    employerIsAgency: boolean | null;
    sourceCode: string;
    sourceName: string;
    externalUrl: string | null;
    lifecycleStatus: LifecycleStatus;
    isLive: boolean;
    workMode: WorkMode | null;
    locations: string[];
    salaries: { formatted: string; contractLabel: string | null; isExplicit: boolean }[];
    publishedAt: string | null;
    firstSeenAt: string;
    workflowStatus: string;
    noteCount: number;
    tagCount: number;
    followUpOn: string | null;
    urls: {
        listing: string;
        cluster: string | null;
    };
};

export type DuplicateQueueItem = {
    id: string;
    score: number;
    ruleVersion: string;
    agencyCapped: boolean;
    employerCompatibility: string;
    createdAt: string;
    left: DuplicateSide;
    right: DuplicateSide;
    urls: {
        compare: string;
    };
};

export type DuplicatesIndexPageProps = {
    openCount: number;
    items: DuplicateQueueItem[];
    pagination: Pagination;
    urls: {
        index: string;
        feed: string;
    };
};

export type DuplicateSignalItem = {
    code: string;
    label: string;
    score: number;
    maxScore: number;
    unknown: boolean;
    status: string;
    summary: string;
};

export type DuplicatesComparePageProps = {
    candidate: {
        id: string;
        score: number;
        proposedDecision: string;
        ruleVersion: string;
        matchKind: string | null;
        userDecision: string | null;
        agencyCapped: boolean;
        employerCompatibility: string;
        employerCompatible: boolean;
        canMerge: boolean;
        staleReason: string | null;
        createdAt: string;
    };
    left: DuplicateSide;
    right: DuplicateSide;
    signals: DuplicateSignalItem[];
    workflowPreview: {
        survivorSide: 'left' | 'right' | null;
        survivorClusterId: string | null;
        absorbedClusterId: string | null;
        resultingStatus: string;
        combinedNoteCount: number;
        combinedTagCount: number;
        tagCapExceeded: boolean;
        earliestFollowUpOn: string | null;
        summary: string;
    };
    urls: {
        index: string;
        same: string;
        different: string;
        skip: string;
    };
};

export type NotificationChannelType = 'discord_dm' | 'discord_webhook';

export type NotificationChannelItem = {
    id: string;
    type: NotificationChannelType;
    name: string;
    discordUserId: string | null;
    discordDmChannelId: string | null;
    hasSecret: boolean;
    isVerified: boolean;
    hasPendingVerification: boolean;
    verificationExpiresAt: string | null;
    verifiedAt: string | null;
    enabled: boolean;
    fallbackChannelId: string | null;
    lastErrorCode: string | null;
    lastErrorMessage: string | null;
    lastFailedAt: string | null;
    urls: {
        update: string;
        destroy: string;
        verify: string;
        resendVerification: string;
        test: string;
    };
};

export type NotificationRuleItem = {
    id: string;
    channelId: string;
    channelName: string;
    rolePresetId: string | null;
    presetName: string | null;
    eventTypes: string[];
    minScore: number;
    deliveryMode: 'immediate' | 'hourly_batch' | 'daily_digest';
    digestHour: number;
    quietHoursEnabled: boolean;
    quietHoursStart: string;
    quietHoursEnd: string;
    quietHoursTimezone: string;
    maxImmediatePerHour: number;
    maxImmediatePerDay: number;
    materialChangeCooldownMinutes: number;
    enabled: boolean;
    urls: {
        update: string;
        destroy: string;
    };
};

export type NotificationDeliveryAttemptItem = {
    id: string;
    attemptNumber: number;
    result: string;
    httpStatus: number | null;
    retryAfterSeconds: number | null;
    errorCode: string | null;
    sanitizedError: string | null;
    finishedAt: string;
};

export type NotificationOutboxItem = {
    id: string;
    channelId: string;
    channelName: string;
    clusterId: string | null;
    sourceCode: string | null;
    eventType: string;
    status: string;
    summaryTitle: string;
    attempts: number;
    notBefore: string | null;
    sentAt: string | null;
    providerMessageId: string | null;
    lastErrorCode: string | null;
    lastErrorMessage: string | null;
    createdAt: string;
    canRetry: boolean;
    attemptHistory: NotificationDeliveryAttemptItem[];
    urls: {
        retry: string | null;
        cluster: string | null;
        source: string | null;
    };
};

export type DiscordBotInvite = {
    applicationId: string;
    installUrl: string;
    serverUrl: string;
};

export type NotificationsIndexPageProps = {
    fakeMode: boolean;
    botInvite: DiscordBotInvite | null;
    channels: NotificationChannelItem[];
    rules: NotificationRuleItem[];
    presets: { id: string; name: string; enabled: boolean }[];
    outbox: NotificationOutboxItem[];
    outboxPagination: Pagination;
    urls: {
        storeChannel: string;
        storeRule: string;
    };
};

/**
 * Analytics dashboards (App\Modules\Analytics\Presentation).
 */
export type AnalyticsChart = {
    id: string;
    title: string;
    kind: 'table' | 'line' | 'bar';
    category: string | null;
    series: string[];
    columns: { key: string; label: string }[];
    rows: Record<string, string | number | null>[];
    sample: number;
    sampleOf: string;
    notes: string[];
};

export type AnalyticsFilters = {
    from: string;
    to: string;
    basis: string;
    source: string;
    role: string;
    seniority: string;
    work_mode: string;
};

export type AnalyticsContext = {
    asOf: string | null;
    timezone: string;
    refreshedAt: string | null;
    version: string;
    builtDays: number;
    basisLabel: string;
    sources: { code: string; name: string; gapDays: number }[];
};

/** The skills that jobs in one preset's part of the feed require and the preset does not name. */
export type MissingSkills = {
    presetName: string;
    jobs: number;
    skills: { name: string; jobs: number; addUrl: string }[];
};

export type AnalyticsPageProps = {
    section: string;
    filters: AnalyticsFilters;
    options: {
        sections: Record<string, string>;
        sources: Record<string, string>;
        roles: Record<string, string>;
        seniorities: Record<string, string>;
        workModes: Record<string, string>;
        bases: Record<string, string>;
    };
    context: AnalyticsContext;
    charts: AnalyticsChart[];
    /** Only on the roles and skills dashboard. */
    missingSkills: MissingSkills[] | null;
    urls: { index: string; export: string };
};

/**
 * Settings (App\Modules\Settings\Presentation\Http\Controllers\SettingsController). A secret's value is never sent.
 */
export type SettingField = {
    field: string;
    label: string;
    type: 'terms' | 'integer' | 'text' | 'secret' | 'toggle' | 'dollars' | 'weekdays' | 'time_of_day' | 'timezone';
    section: string | null;
    help: string | null;
    /** A list of ISO weekday numbers (1 = Monday) for `weekdays`. */
    value: string | number | boolean | number[] | null;
    isSet: boolean;
    origin: 'saved' | 'env' | 'default';
    /** Toggle field => the value it must have for this field to be shown; empty means always shown. */
    visibleWhen: Record<string, boolean>;
};

export type SettingsGroup = {
    key: string;
    title: string;
    description: string;
    url: string;
    settings: SettingField[];
};

export type SettingsPageProps = {
    groups: SettingsGroup[];
    /** Sends a test message to each of the admin's Discord channels. */
    discordTestUrl: string;
    presetsUrl: string;
    /** Saves the admin's own timezone (users.timezone). */
    timezoneUrl: string;
    /** Every IANA timezone the server accepts. */
    timezones: string[];
};

/** The order of a sortable table, as the server applied it. */
export type SortState = {
    key: string;
    direction: 'asc' | 'desc';
};

/** An employer the user has blocked, as shown next to its listings. */
export type EmployerBlock = {
    unblockUrl: string;
};

/**
 * Blocked companies (App\Modules\Workflow\Presentation\Http\Controllers\BlockedCompanyController).
 */
export type BlockedCompaniesPageProps = {
    companies: {
        id: string;
        name: string;
        reason: string | null;
        blockedAt: string;
        unblockUrl: string;
    }[];
    /** Stored employer names matching what is being typed. */
    suggestions: string[];
    settingsUrl: string;
};
