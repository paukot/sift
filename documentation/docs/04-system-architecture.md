# System architecture

## 1. Architectural style

Use a modular monolith for the web application and a single isolated Playwright worker. The monolith owns all durable state and business rules. The browser worker performs constrained acquisition and returns data; it does not own listings, matching, or policy decisions.

```mermaid
flowchart LR
    S[Laravel Scheduler] --> P[Poll source job]
    P --> G[Policy gate]
    G --> A[Source adapter]
    A -->|HTTP/feed/sitemap| W[Job boards]
    A -->|approved browser request| B[Playwright worker]
    B --> W
    A --> R[(Raw artifact store)]
    A --> N[Normalize and validate]
    N --> DB[(PostgreSQL)]
    DB --> D[Snapshot and deduplicate]
    D --> M[Match and rank]
    M --> O[(Notification outbox)]
    M --> AI[Optional Gemini queue]
    O --> DC[Discord delivery]
    DB --> AN[Daily analytics facts]
    UI[Inertia React UI] --> DB
    REDIS[(Redis)] --- P
    REDIS --- A
    REDIS --- M
    REDIS --- O
```

## 2. Module boundaries

```text
app/
  Modules/
    Sources/
      Domain/
      Application/
      Infrastructure/
      Presentation/
    Ingestion/
    Listings/
    Taxonomy/
    Deduplication/
    Matching/
    Workflow/
    Summaries/
    Notifications/
    Analytics/
    Operations/
  Shared/
    Clock/
    Database/
    Http/
    Queue/
    Observability/
resources/js/
  pages/
  features/
  components/
  contracts/
playwright-worker/
  src/contracts/
  src/sources/
  src/security/
  fixtures/
docs/
```

### Module responsibilities

- **Sources:** source registry, effective policy, adapter capabilities, schedules, and health.
- **Ingestion:** runs, cursors, acquisition orchestration, raw artifacts, quarantine, and retry classification.
- **Listings:** canonical listing identity, observations, snapshots, salary records, and lifecycle.
- **Taxonomy:** versioned aliases for roles, technologies, seniority, contracts, languages, and locations.
- **Deduplication:** candidate generation, similarity evidence, vacancy clusters, and manual overrides.
- **Matching:** preset versions, eligibility, ranking, evidence, and feed projections.
- **Workflow:** private statuses, events, notes, tags, and reminders.
- **Summaries:** AI provider boundary, schemas, prompts, budgets, and summary provenance.
- **Notifications:** rules, outbox, Discord adapter, delivery attempts, quiet hours, and digests.
- **Analytics:** versioned daily facts, trend calculations, and chart query services.
- **Operations:** source incidents, retention, audit log, diagnostics, and system health.

Modules communicate through explicit commands, query services, and versioned domain events. Do not hide cross-module behavior in Eloquent observers.

## 3. Acquisition contract

Each source adapter declares capabilities rather than pretending every board behaves the same:

```php
interface SourceAdapter
{
    public function capabilities(): SourceCapabilities;
    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage;
    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing;
    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate;
}
```

The application wraps every call in a policy-enforcing client. Adapters never receive an unrestricted HTTP client.

`SourceCapabilities` includes:

- acquisition methods: API/feed/sitemap/HTTP/browser/manual;
- incremental cursor support;
- detail fetch requirement;
- publication/expiration availability;
- raw and description retention support;
- allowed AI processing;
- safe request rate and concurrency.

`AcquiredListing` contains data plus provenance, not database models. `ListingCandidate` is a validated canonical DTO. Invalid candidates are quarantined with machine-readable reasons.

## 4. Ingestion flow

### 4.1 Schedule

The Laravel scheduler invokes `sources:schedule` every minute (`schedule:work` / lerd `schedule` worker) to dispatch `PollSource` jobs on the `poll` queue for enabled, approved/restricted sources whose deterministic jittered interval and `PollingWindow` (`Mon-Fri 08:00-18:00 Europe/Warsaw` for real boards) are due.

### 4.2 Discovery

Each adapter reads only policy-allowlisted hosts and paths through `PolicyEnforcingHttpClient`. After each page commits inside a PostgreSQL transaction, the optimistic-locked `source_cursors` row (`version` compare-and-swap) persists the opaque cursor position and tallies so retries resume rather than restarting.

### 4.3 Fetch

Adapters with `requiresDetailFetch = false` (`no_fluff_jobs`, `bulldogjob`) normalize inline during discovery. Two-stage adapters (`just_join_it`, `the_protocol`) record durable `ingestion_fetch_tasks` (`pending`, `activated_at` bounded by `max_fetches_per_run`, staggered `not_before` rate waits, and `recheck_after_days`) and dispatch bounded `FetchListing` jobs on the `fetch` queue; stale or stranded tasks are recovered by `ingestion:dispatch-pending-fetches` and `ingestion:finalize-stuck-runs`.

### 4.4 Store and normalize

1. Validate HTTP status, MIME content type, response size, and redirects per hop; trip the circuit breaker on `AccessBlocked` (`401`/`403`/`429`/challenge).
2. Hash descriptions to normalized SHA-256 (`description_hash`) and skip `RawSourceRecord` storage when `raw_body_days` is `0`.
3. Map raw adapter payloads into `ListingCandidate`, quarantining invalid candidates into `quarantined_records` without aborting valid siblings.
4. Normalize via versioned `Taxonomy` dictionaries (`Role`, `Seniority`, `WorkMode`, `Contract`, `Technology`, `Language`, normalized locations/cities) and upserted `employers`.
5. Write an immutable `listing_snapshots` row (with `hash_version` and `canonical_content`) only when the normalized business content hash changes, plus field-level `listing_change_events`.
6. Record idempotent `listing_observations` (`discovery` / `detail` per run, listing, kind).

### 4.5 Missing and removed listings

`LifecycleThresholdsResolver` applies defaults (`stale_after: 2`, `removed_after: 4`) or per-source overrides (`3` / `6` for list-crawled `no_fluff_jobs` and `bulldogjob`). Only **complete, non-truncated, successful** runs advance `missing_run_count` and transition listings `active -> stale -> removed`; returning listings reactivate cleanly with `missing_run_count = 0`. See [ADR-0004](../adr/0004-ingestion-pipeline.md).

## 5. Queue topology

- `poll`: source-level scheduling and discovery.
- `fetch`: permitted HTTP/feed/detail retrieval.
- `browser`: requests to the Playwright worker.
- `normalize`: parsing, canonical mapping, and snapshot commit.
- `deduplicate`: candidate and cluster updates.
- `match`: preset evaluation and feed projection.
- `ai`: optional Gemini calls.
- `notifications`: outbox delivery and digests.
- `analytics`: daily facts and recalculation.
- `maintenance`: retention, lifecycle, review reminders, and repair.

Slow browser and AI queues must never consume workers needed for ingestion and notifications.

Every queued job defines:

- stable idempotency key;
- timeout and maximum attempts;
- retryable versus permanent failures;
- bounded exponential backoff with jitter;
- correlation ID and source/run context;
- unique database constraints as the final duplicate defense.

## 6. Events and consistency

Use transactionally recorded domain events or an outbox. Dispatch downstream work after the transaction commits.

Important events:

- `SourcePollCompleted`
- `ListingDiscovered`
- `ListingSnapshotChanged`
- `ListingLifecycleChanged`
- `ClusterMembershipChanged`
- `PresetVersionActivated`
- `MatchEvaluationChanged`
- `HighValueMatchCreated`
- `MaterialListingChangeDetected`
- `SummaryGenerated`
- `NotificationQueued`

Consumers must tolerate duplicate delivery. Event payloads use IDs and versions rather than embedding full descriptions.

## 7. Playwright boundary

The worker accepts a versioned request such as:

```json
{
  "schemaVersion": 1,
  "operation": "extract_listing",
  "source": "example_source",
  "url": "https://allowed.example/job/123",
  "correlationId": "uuid",
  "timeoutMs": 20000,
  "adapterVersion": "1.2.0"
}
```

Security and reliability controls:

- source and host allowlist;
- no arbitrary script or selector supplied by a user;
- navigation, CPU, memory, and response-size limits;
- fresh browser context per task;
- downloads disabled;
- private-network and file URL access blocked;
- trace/screenshot only on configured failures;
- artifacts redacted and expired;
- one structured result or classified failure;
- source circuit breaker after repeated challenges or parser failures.

Use a queue contract rather than a synchronous dependency where possible. Laravel can continue processing other sources while the browser worker is unavailable.

## 8. Search and feed read model

The transactional schema remains normalized. Build a `cluster_feed_items` projection containing the current representative listing, best active match, user state, source count, last material change, and display-ready normalized fields.

The feed query applies indexed filters and stable ordering:

1. match score descending;
2. source publication time descending;
3. first-seen time descending;
4. cluster ID ascending.

Use cursor pagination. Avoid deep offset pagination.

## 9. Failure classes

| Class | Example | Action |
|---|---|---|
| Retryable transport | timeout, transient 5xx | bounded retry with jitter |
| Rate limited | 429 with retry hint | honor hint; reduce source rate |
| Policy blocked | disallowed path or expired review | no request; permanent until policy update |
| Access blocked | 401/403/CAPTCHA | stop source run and open incident |
| Parse changed | required field/selector missing | quarantine; trip circuit breaker at threshold |
| Invalid domain data | malformed salary | store warning or quarantine; never invent value |
| Duplicate job execution | redelivery | idempotent no-op via unique key |
| AI unavailable | quota/5xx | defer or skip; core flow continues |
| Discord unavailable | 429/5xx | outbox retry; preserve final status |

## 10. Architecture invariants

- Source content is untrusted input.
- Every normalized field has source and snapshot provenance.
- A cluster never replaces or deletes its member listings.
- User state belongs to a user and cluster, not a source listing.
- AI cannot mutate source facts, match scores, or workflow.
- Source policy is checked before network access and before storage/AI use.
- Redis loss may delay work but cannot lose durable state.
- A failed source cannot create mass removals.
- All times are stored in UTC.
- Currency values use exact decimal/integer representations, never floats.
