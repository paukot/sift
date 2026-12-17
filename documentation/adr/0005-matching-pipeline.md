# ADR-0005: Deterministic matching, exact-identity clusters, the personal feed and the private workflow

- Status: Accepted
- Date: 2026-12-16

## Context

Phase 3 turns stored snapshots into a personal feed the admin can trust and manage. Three promises had to hold without any AI: the same snapshot and preset version always give the same evaluation, every inclusion and exclusion can be explained from stored evidence, and job state can be managed with Gemini switched off ([ADR-0002](0002-deterministic-core-optional-ai.md)). The feed also had to stay fast at the 100,000-listing target and had to keep the admin's own decisions (saved, applied, dismissed) separate from shared market data, so a listing that changes, moves between sources or disappears never rewrites what the admin decided.

## Decision

### 1. Preset versions are immutable and validated before they exist

A preset is a name and a stable identity; its content lives in numbered, immutable versions. A version stores the parsed configuration, its hash, the matcher version and the ranking version it was written under. Editing creates a new version; nothing updates one in place. Exactly one version per preset is active, and activating one (also as a rollback) only moves the pointer. The document is validated by a typed parser, which rejects unknown keys, out-of-range numbers and terms that are not in the taxonomy, and reports every violation at once. Two templates (PHP/Laravel, Playwright/TypeScript) are installed per admin from code against the `core-2` dictionary.

### 2. Evaluation is a pure function, and the result is stored once

`PresetEvaluator` takes a configuration, an input built from one snapshot and an evaluation time, and returns eligibility, a score, its components and adjustments, and a list of reasons. It reads no database, clock or random source. Money is compared only in its own currency, period and tax basis (`conversion: none`); scoring uses integer permille arithmetic and fixed rounding, so there is no float drift.

- Eligibility (hard failures) and score are separate. Components and reasons are computed even for an ineligible listing, so an exclusion has the same kind of evidence as an inclusion. An unknown value is handled by the preset's explicit unknown policy (`allow`, `penalize`, `reject`), never silently.
- Reasons carry a stable code, a severity, the component they concern and scalar evidence in a fixed key order. `EvaluationResult::canonicalJson()` is the canonical serialisation: identical inputs give identical bytes.
- An evaluation row is identified by an `input_hash` over the snapshot id and content hash, the preset version id and configuration hash, the dictionary version, the matcher, ranking and conversion versions, and the evaluation time. The hash is unique, so a duplicate queue delivery writes nothing. Evaluation rows are never updated; a behaviour change increments `MatchingVersions` and says whether history is recalculated.
- Evaluation runs on ingestion (a queued job after a snapshot is written) and on activation (a recalculation over stored current snapshots). Only a current snapshot of a live listing is evaluated, and only against active versions of enabled presets.

### 3. Preview uses the same evaluator and has no way to write

`PreviewPreset` evaluates a draft document or a stored version over the current snapshot of every live listing and keeps only counts, the most common exclusion reasons, an alert estimate and ten samples each way. It receives no evaluation, feed or notification repository, so it cannot leave anything behind. The preview of a stored version is tested to predict what activation then stores. To make a preview of 100,000 snapshots fit its budget, `EloquentSnapshotFactsReader` reads plain rows and a fixed number of batched queries per chunk instead of Eloquent models, and `find()` and the chunked read share one `assemble()` so the two cannot disagree.

### 4. Clusters start as exact source identity

Every source listing is its own vacancy: a `job_cluster` with one member and the decision type `exact` (`exact-1`). The cluster, not the listing, is what the user sees, links to and decides about, so the later merge of the same vacancy across boards (Phase 4) changes who belongs to a cluster without changing any page or any workflow state. Clusters close when their last member is removed and reopen when one returns.

### 5. The feed is a projection with a total order

`cluster_feed_items` holds one row per user and cluster, written by `ProjectFeed` (`feed-1`) from the stored evaluations: the best eligible evaluation across the user's presets and the cluster's members decides the row. The order is score, then publication time (unpublished last), then first-seen time, then cluster id, so two rows never tie and no result depends on row order. Paging is keyset-based with an opaque, validated cursor, so a deep page costs the same as the first. Rebuilding the feed from evaluations reproduces the same rows.

### 6. Personal workflow belongs to the user and the cluster

Job state is stored per user and cluster, created lazily (no row means `new`), and never per source listing.

- There are eleven statuses with an explicit transition table. `dismissed` and `archived` are holding states: nothing leaves them except a restore, which returns the vacancy to the status it had before (read from the timeline, not stored a second time).
- Every move writes an immutable event with an origin (`manual`, `bulk`, `restore`), a reason and a database-assigned sequence. A trigger refuses updates and direct deletes of events; deleting a user still cascades.
- Notes, tags (at most ten per vacancy, case-insensitive), a follow-up date and a next action live next to the state. Bulk actions are limited to "seen" and "dismiss", at most 200 vacancies, all or nothing.
- The status is mirrored into `cluster_feed_items.workflow_status` in the same transaction. The projection's upsert never overwrites it, and a new feed row starts with the status the user already set. The default feed hides `dismissed` and `archived`.
- `workflow:export {user}` prints the user's states, events, notes and tags as versioned JSON.

Matching and Workflow call each other only through application contracts (`JobStatusReader` read by Matching, `FeedWorkflowStatusWriter` implemented in Matching), and presentation layers see no types of the other module.

### 7. None of this resolves the summary provider

No use case in this decision calls Gemini. The gate test switches the fake off (`sift.fakes.gemini=false`), which makes resolving `SummaryProvider` throw, and still records, evaluates, clusters, projects, explains and manages job state, with no outbound request.

## Consequences

### Positive

- An evaluation can be replayed from its stored snapshot and version and compared byte for byte; a surprising result is explained by its stored evidence, not reconstructed.
- Activation, rollback and dictionary changes never rewrite history; they add evaluations under new identities.
- Admin decisions survive source churn because they hang off the cluster.
- Measured on the test profile with 100,000 rows: feed p95 is about 6 ms against a 500 ms budget; a preview over 100,000 current snapshots took about 6.4 seconds against a 10 second budget (29.5 seconds before the snapshot reader stopped hydrating models).

### Negative

- Evaluations accumulate: each changed snapshot and each activation adds rows. Retention is not decided yet.
- The feed projection duplicates data and has to be kept in step; `feed:rebuild` is the repair.
- The preview is synchronous and has about 3.6 seconds of margin on a development laptop; a much larger stock or a slower host needs a queued preview.
- Scores are fixed when evaluated. Activating a new dictionary version does not recalculate by itself.
- Text search in the feed is a case-insensitive substring match, page size is fixed, and the preset editor edits the JSON document as text.
- Follow-up dates are stored but nothing reminds the admin of them until notifications exist.

## Amended 2026-12

- **matcher-3:** preset documents are schema 2. Unknown office days of a hybrid listing follow their own `officeFrequency` policy (schema 1 documents read as `penalize`), and the office days a board states are compared with the preset maximum. A preset may leave salary out (`considerSalary: false`).
- **ranking-2:** the skills component adds stack fit, the share of the listing's required skills the preset knows, when the listing marks skills as required (docs/06, section 5). Listings without required-level skills score as under ranking-1.
- **period-1:** a preset may opt into period-only salary conversion (`salaryConversion: period`). The conversion version is part of the evaluation identity, so it is per preset. Currency conversion stays rejected, as below.
- History is still never rewritten. The versions are part of each evaluation's identity, so new evaluations are added next to the old ones: `presets:recalculate` after a deploy, then `feed:rebuild`.

## Alternatives considered

- **Score with a model or let Gemini rank:** rejected; it would make evaluations non-reproducible and unexplainable, against ADR-0002.
- **Mutable presets with an audit log:** rejected; "same preset version" would not name a fixed thing, and a replay would need the log.
- **Compute the feed per request from evaluations:** rejected; the join across presets, members and workflow state is the part that grows with the stock, and a projection with a total order is simpler to page and to test.
- **Workflow state on the source listing:** rejected; cross-source merging would then have to merge decisions.
- **Offset paging:** rejected; deep pages cost more and shift while the admin works.
- **Float scoring and currency conversion:** rejected; rounding and exchange-rate drift would break determinism, so comparison happens only between comparable money. Period conversion with fixed integer factors (amended above) keeps that property.

## Revisit when

- Cross-source merging ships (Phase 4): the cluster decision types beyond `exact`, and what a merge or split does to the evaluations and workflow state of the clusters involved.
- Notifications ship (Phase 5): follow-up reminders and alerts above a preset's notification threshold.
- The stock or the preview time outgrows the budgets above, or evaluation history needs a retention rule.
- A dictionary change should recalculate evaluations automatically.
