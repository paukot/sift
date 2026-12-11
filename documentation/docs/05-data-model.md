# Canonical data model

## 1. Modeling principles

- Preserve source records beneath normalized views.
- Preserve history without duplicating unchanged full content.
- Separate shared market entities from private user entities.
- Preserve uncertainty and original salary context.
- Version every rule set that can change a derived result.
- Use relational fields for identity and frequent filters; use `jsonb` for variable evidence and source-specific attributes.

## 2. Entity overview

```mermaid
erDiagram
    SOURCES ||--o{ SOURCE_POLICIES : has
    SOURCES ||--o{ INGESTION_RUNS : executes
    SOURCES ||--o{ SOURCE_LISTINGS : publishes
    SOURCE_LISTINGS ||--o{ LISTING_OBSERVATIONS : observed
    SOURCE_LISTINGS ||--o{ LISTING_SNAPSHOTS : versions
    LISTING_SNAPSHOTS ||--o{ SALARY_RANGES : contains
    LISTING_SNAPSHOTS ||--o{ SNAPSHOT_TERMS : classified
    JOB_CLUSTERS ||--o{ JOB_CLUSTER_MEMBERS : contains
    SOURCE_LISTINGS ||--o{ JOB_CLUSTER_MEMBERS : joins
    ROLE_PRESETS ||--o{ ROLE_PRESET_VERSIONS : versions
    ROLE_PRESET_VERSIONS ||--o{ MATCH_EVALUATIONS : evaluates
    LISTING_SNAPSHOTS ||--o{ MATCH_EVALUATIONS : input
    USERS ||--o{ USER_JOB_STATES : owns
    JOB_CLUSTERS ||--o{ USER_JOB_STATES : tracked
    MATCH_EVALUATIONS ||--o{ NOTIFICATION_OUTBOX : triggers
    LISTING_SNAPSHOTS ||--o{ AI_SUMMARIES : summarized
```

## 3. Identity and tenancy

### `tenants`

- `id` UUID
- `name`
- `mode`
- timestamps and soft-delete timestamp

### `users`

- `id` UUID
- `tenant_id`
- local identity/email
- display name
- locale
- timezone
- timestamps and soft-delete timestamp

Create one default tenant and user in the MVP. All private records still carry ownership.

## 4. Sources and policy

### `sources`

- `id`
- stable `code`
- display `name`
- `base_url`
- `enabled`
- current health and policy status
- timestamps

### `source_policies`

Immutable effective-dated versions:

- source and version
- status and acquisition method
- automation/raw/description/AI permissions
- allowed/forbidden path rules
- requests per minute and max concurrency
- raw and normalized retention
- attribution requirements
- terms/robots review timestamps
- next review date, reviewer, decision notes
- `effective_from`, `effective_to`

### `source_cursors`

- source and cursor kind
- serialized cursor value
- adapter version
- last successful run
- lock/version column for optimistic concurrency

### `ingestion_runs`

- source and effective policy
- adapter version and correlation ID
- start/end/status
- request, discovered, created, changed, unchanged, missing, and error counts
- structured metrics

### `ingestion_errors`

- run and optional listing reference
- failure category and code
- sanitized message/context
- retryable flag
- timestamp

### `raw_source_records`

- source/run/external identity
- canonical URL
- content hash and content type
- object-storage key or compressed body
- sanitized HTTP metadata
- retrieved and expiry timestamps
- deletion timestamp

Create this row only when policy allows raw retention.

## 5. Canonical listing history

### `source_listings`

Durable identity, not a mutable content dump:

- `id`
- `source_id`
- `external_id`, nullable only when unavailable
- `canonical_url`
- `employer_id`
- `current_snapshot_id`
- source lifecycle status
- source publication/expiration timestamps
- first seen, last seen, last successful check
- successful missing-run count
- removed/reactivated timestamps

Unique constraints:

- `(source_id, external_id)` where external ID is present;
- `(source_id, canonical_url)` fallback.

### `listing_observations`

- listing and ingestion run
- observed timestamp
- result: present, absent, blocked, malformed, unavailable
- content hash and optional snapshot
- HTTP status and availability signal

An unchanged successful check creates an observation but no new snapshot.

### `listing_snapshots`

- listing and monotonic snapshot number
- observed, valid-from, valid-to
- adapter, parser, normalizer, and dictionary versions
- normalized content hash
- title and normalized title
- description and description hash, subject to policy
- employer
- role/seniority/work-mode/office-frequency fields
- normalized location and language data
- source attributes
- field confidence and warnings
- raw record reference when permitted

Use child tables for frequently queried many-to-many facts.

### `snapshot_terms`

- snapshot
- taxonomy term
- relation: role, skill, seniority, language, location, contract
- requirement: required, preferred, optional, mentioned, excluded
- confidence
- evidence reference

### `salary_ranges`

Each contract-specific range is separate:

- snapshot
- contract taxonomy term
- min/max exact amount
- currency
- period: hour/day/month/year/unknown
- tax basis: gross/net/net-plus-VAT/unspecified
- FTE/hours context
- explicit versus inferred
- optional converted values
- exchange-rate and conversion-model references

Do not force incomparable salary ranges into one column.

### `listing_change_events`

- old/new snapshot
- field code
- old/new structured values
- materiality
- detected timestamp

### `source_status_events`

- from/to source lifecycle
- reason code
- ingestion run
- occurred timestamp

## 6. Employers and taxonomy

### `employers`

- canonical and normalized names
- domain and country where known
- agency indicator
- timestamps

### `employer_aliases`

- employer/source/alias
- normalized alias
- confidence and user verification

### `taxonomy_versions`

- type or bundle version
- status
- created/activated timestamps
- change notes

### `taxonomy_terms`

- type: role, technology, seniority, contract, language, location
- canonical code and display name
- optional parent
- active flag

### `taxonomy_aliases`

- term and dictionary version
- alias and normalized alias
- language
- match mode: exact phrase, token, regex approved by admin
- source scope where necessary

Examples:

- `PHP 8`, `PHP8` → `php`
- `Laravel Framework` → `laravel`
- `Playwright`, common typo `Playwraith` → `playwright`
- `Type Script`, `TS` in a technology context → `typescript`
- `regular` → `mid`
- `Warszawa`, `Warsaw` → one canonical city

Avoid global expansion of ambiguous aliases such as `TS` unless context confirms technology usage.

## 7. Deduplicated vacancies

### `job_clusters`

- `id`
- representative listing
- active/closed state
- first seen and last active
- timestamps

### `job_cluster_members`

- cluster and source listing
- active membership
- decision type: exact, automatic, suggested-confirmed, manual
- rule version, similarity score, evidence
- added/removed timestamps

### `dedup_candidates`

- left/right source listing
- rule version
- score/evidence
- proposed decision
- user decision and timestamps

### `dedup_overrides`

- user
- pair
- `SAME` or `DIFFERENT`
- reason and timestamp

A manual `DIFFERENT` override prevents future automatic merges.

## 8. Presets and evaluations

### `role_presets`

- tenant and owner
- name/description
- enabled and priority
- active version
- timestamps

### `role_preset_versions`

- preset and version number
- validated JSON configuration
- configuration hash
- matcher/ranking versions
- creator and activation time

### `match_evaluations`

- source listing, snapshot, and cluster
- preset version
- evaluation timestamp
- eligible flag and 0–100 score
- hard failures, component scores, and evidence
- matcher/ranking/dictionary versions
- input hash

Unique deterministic input identity prevents duplicate evaluations.

### `cluster_feed_items`

Read projection:

- cluster and user
- representative listing/snapshot
- best matching preset and score
- current workflow status
- source count
- material-change timestamp
- denormalized filter/sort columns
- projection version and update time

## 9. Private workflow

### `user_job_states`

- user and cluster, unique pair
- current status
- source listing used to apply
- saved/applied/next-action/archived timestamps

### `user_job_state_events`

- old/new status
- reason
- timestamp

### `user_job_notes`

- user/cluster
- note text
- timestamps

### `tags` and `user_job_tags`

User-owned labels. No private note or status may be copied into a shared listing or cluster.

## 10. AI and notifications

### `ai_summary_jobs`

- snapshot/provider/model
- prompt/schema versions
- input hash
- status, attempts, budget decision, timestamps

### `ai_summaries`

- job and snapshot
- validated structured output
- display summary and evidence map
- uncertainty/validation flags
- token/cost metrics
- generation and invalidation timestamps

### `notification_channels`

- user/type/name
- encrypted secret reference or Discord identity
- enabled/configuration

### `notification_rules`

- user/preset/channel
- event types, minimum score
- immediate/digest schedule
- quiet hours and enabled flag

### `notification_outbox`

- user/channel/cluster/preset version
- event type and event version
- unique idempotency key
- render data or payload
- queued/sent/failed/suppressed state
- attempts, not-before, sent time, sanitized error

### `notification_delivery_attempts`

- outbox item and attempt number
- start/end/result
- response metadata without secrets
- error code

## 11. Analytics

### `daily_market_facts`

Dimensions include date, source, role, seniority, location, work mode, contract, and count basis. Measures include active/new/removed/reactivated/salary-known counts, compatible salary statistics, source-health status, and aggregation version.

### `daily_technology_facts`

- date
- technology
- optional role/seniority dimensions
- active/new/removed counts
- aggregation version

### `exchange_rates`

- pair/rate/date/provider/retrieval time

Exchange-rate conversion is optional and always records provenance. Tax-basis conversion is a separate future model.

## 12. Index and partition guidance

Initial indexes:

- source listing unique identities;
- observations by listing/time;
- snapshots by listing/validity and content hash;
- salary context and range;
- snapshot terms by term/snapshot/requirement;
- cluster membership by listing and cluster;
- evaluations by preset/eligible/score and deterministic input hash;
- feed projection by user/status/score/time;
- outbox by status/not-before and unique idempotency key;
- ingestion runs by source/start/status;
- daily facts by date and common dimensions.

Do not partition prematurely. Consider monthly observation/snapshot partitioning after measured table size or maintenance time warrants it.

## 13. Retention and deletion relationships

Deleting prohibited source text must cascade or schedule invalidation of:

- raw artifacts;
- snapshot description text and search vectors;
- AI input/debug data;
- summaries derived from that text;
- notification payload copies containing that text;
- caches and exports.

Keep non-reconstructive aggregate counts only when policy permits. Backups age deleted data out according to the documented backup retention.
