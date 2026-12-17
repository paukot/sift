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
- `tenant_id`: each account has its own tenant of mode `personal` (the first admin's keeps `single_admin`)
- local identity/email
- `role`: `admin` or `member`, check constraint, default `member` ([ADR-0012](../adr/0012-multiple-personal-accounts.md))
- display name
- locale
- timezone
- `feed_last_visited_at`, `feed_previous_visited_at` (nullable): the running feed visit and the one before it. A visit ends after 30 minutes without opening the feed; vacancies first seen or materially changed after the previous one are marked on the card
- timestamps and soft-delete timestamp

`AdminSeeder` creates the first tenant and the admin; further accounts are members the admin creates. All private records carry ownership. A deactivated member is soft deleted and keeps their rows.

## 4. Sources and policy

### `sources`

- `id`
- stable `code`
- display `name`
- `base_url`
- `enabled`
- current health and policy status
- circuit breaker state (`circuit_state`: `closed`/`open`/`half_open`, `circuit_opened_at`, `circuit_reason`, `circuit_cooldown_seconds`)
- timestamps

### `source_policies`

Immutable effective-dated versions:

- source and version
- status and acquisition method
- automation/raw/description/AI permissions
- allowed/forbidden path rules
- `polling_window` (optional `jsonb`: timezone, weekdays, local `start`/`end`)
- requests per minute and max concurrency
- raw and normalized retention
- attribution requirements
- terms/robots review timestamps
- next review date, reviewer, decision notes
- `effective_from`, `effective_to`

### `source_cursors`

- source and cursor kind (`discovery`; unique together)
- serialized cursor value (jsonb): the adapter's opaque `position` and `pages_fetched`, the `run_id` that last advanced it, `completed` (the last pass reached the end; the position is then back at the start) and that run's `progress` tallies
- adapter version (a cursor written by another adapter version is discarded)
- last successful discovery pass (`last_success_at`)
- lock/version column for optimistic concurrency: the cursor is rewritten after every committed discovery page in the same transaction as the page, with compare-and-swap on `version`, so a retried run resumes at the next page and a concurrent writer is rejected

### `ingestion_run_seen_listings`

Working set of one run: the external ids its discovery saw (primary key run + external id, removed with the run). It feeds listing lifecycle and is cleared when the run is finalised; it is never carried in a queue payload.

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

### `ingestion_fetch_tasks` (Phase 2)

Durable detail-fetch work items for two-stage adapters (`just_join_it`, `the_protocol`), keyed with at most one open (`pending`/`running`) task per `(source_id, external_id)`:

- `id`, `ingestion_run_id`, `source_id`, `external_id`, `url`, `hints` (`jsonb`)
- `state` (`pending`, `running`, `done`, `failed`, `skipped`), `attempts`
- `activated_at`, `not_before`, `started_at`, `finished_at`, `last_error_code`

### `quarantined_records` (Phase 2)

Stores rejected candidates (`InvalidDomainData`) and isolated parse failures for admin review or discard without aborting the run:

- `id`, `ingestion_run_id`, `source_id`, `external_id`, `canonical_url`
- `failure_category`, `reason_code`, `message`, `raw_payload` (`jsonb`, scrubbed), `status`, `discarded_at`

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

Implementation notes (Phase 2): `external_id` and `canonical_url` are both required and both unique per source. The lifecycle status is `active`, `stale` or `removed`. `last_checked_at` is the last successful content check, `last_seen_at` the last sighting (discovery or detail) and `last_detail_fetched_at` the last detail fetch, which drives rechecks. `missing_run_count` counts successive successful, complete runs that omitted the listing. `removed_at` keeps the last removal time after a reactivation; the transition history is in `source_status_events`.

### `listing_observations`

- listing and ingestion run
- observed timestamp
- result: present, absent, blocked, malformed, unavailable
- content hash and optional snapshot
- HTTP status and availability signal

An unchanged successful check creates an observation but no new snapshot.

Implementation notes (Phase 2): an observation has a `kind` (`discovery` for a sighting in a discovery page, `detail` for a detail fetch) and is unique per `(listing, run, kind)`, so a replayed record is a no-op. An `absent` discovery observation is written for a listing a complete, successful run omitted. Only `present` and `absent` are written so far.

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

Implementation notes (Phase 2): a snapshot also stores `hash_version` (the version of the content-hash scheme), `published_at` and `expires_at`, `policy_version` and `canonical_content`, the exact normalized payload that was hashed (changes between two snapshots are derived from it). The hash covers only normalized business content (title, employer, role, seniority, work mode, locations, contracts, salaries, technologies, languages, publication and expiry times, description hash); adapter, parser, normalizer, dictionary and policy versions, provenance, confidences, warnings and source attributes are excluded, so a parser bump alone never creates a snapshot. At most one snapshot per listing is open (`valid_to IS NULL`). Unknown term codes are kept in `source_attributes.unmapped_terms` with an `unmapped_term:{type}:{code}` warning.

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

Implementation notes (Phase 2): amounts are `bigint` minor units (grosz, cent) and a database check requires `0 <= min <= max` with at least one bound. The FTE/hours context, converted values and exchange-rate references are not implemented yet.

### `listing_change_events`

- old/new snapshot
- field code
- old/new structured values
- materiality
- detected timestamp

Implementation notes (Phase 2): one event per changed field between consecutive snapshots; the first snapshot of a listing writes none. Field codes: `title`, `employer`, `role`, `seniority`, `work_mode`, `locations`, `contract`, `salary`, `technologies`, `languages`, `description`, `published_at`, `expires_at`. Salary, title, seniority, work mode, locations, contract and technologies changes are `material`, the rest `minor`.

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

Implementation notes (Phase 2): the employer identity is its normalized name (the taxonomy matching form: case, punctuation and Polish diacritics folded; legal-form suffixes are not stripped). An alias is unique per `(source, normalized alias)` and a known alias of a source wins over a name match.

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

- tenant and user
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
- denormalized filter/sort columns, including technology, city and contract type lists (`jsonb`, GIN). City and contract cover every live member; technologies are those of the representative listing. After the projection version changes, `php artisan feed:rebuild` fills existing rows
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

### `user_external_applications`

Applications to vacancies Sift never listed, entered by hand:

- user
- company, title, optional `http`/`https` link
- application date and stage (`applied`, `interviewing`, `offer`, `rejected`, `withdrawn`)
- optional channel, follow-up date, next action and notes
- timestamps

The applications page lists these together with the `user_job_states` rows at an application stage, and the personal workflow export includes them. A vacancy Sift fetched is added from the same page by searching all collected vacancies, not only the user's feed: it is recorded as a `user_job_states` application (date, board, stage, follow-up and first note in one change), never as a row of this table.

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
