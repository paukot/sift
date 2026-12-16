# ADR-0006: Cross-source deduplication, workflow reconciliation and source expansion

- Status: Accepted
- Date: 2026-12-16

## Context

Phase 3 introduced `job_clusters` as exact source identity: one source listing per cluster (`exact-1`). When multiple permitted boards publish the same vacancy, the owner sees duplicate rows in the feed and would otherwise track notes, tags and status separately per copy. Phase 4 adds cross-source deduplication and audits all four existing source adapters against the per-source exit gate.

Three constraints shaped the design:

1. **No AI or embeddings dependency** ([ADR-0002](0002-deterministic-core-optional-ai.md)): similarity scoring and blocking must be pure, deterministic, integer-arithmetic functions over normalized snapshot facts.
2. **Metadata-only source policies** ([ADR-0003](0003-policy-gated-source-adapters.md)): all five implemented adapters (`just_join_it`, `no_fluff_jobs`, `bulldogjob`, `the_protocol`, `pracuj_pl`) run under `RESTRICTED` policies with `store_description=false` and `third_party_ai=false`.
3. **Private workflow immutability**: `user_job_states` belong to `(user, cluster)` and `user_job_state_events` are immutable under a PostgreSQL trigger, so merging clusters cannot rewrite or delete historical events.

## Decision

### 1. Bounded blocking keys avoid all-pairs comparison

`BlockingKeyBuilder` (`blocking-1`) deterministically emits short SHA-256 keys in five families into `listing_blocking_keys`:

- normalized employer + normalized title (`emp_title`);
- normalized employer + role + normalized city or remote (`emp_role_loc`);
- normalized employer + sorted technology signature + two half-overlapping publication buckets (`emp_tech_win_a` / `emp_tech_win_b`);
- permitted description fingerprint (`desc_fp`, only when a hash is present);
- canonical employer domain + comparable salary context + two half-overlapping salary buckets (`domain_sal_a` / `domain_sal_b`).

`CandidateFinder` restricts lookups to cross-source listings and skips any block larger than `sift.deduplication.block_cap` (default 50), recording it as `block_too_large` instead of comparing large agency/generic blocks exhaustively.

### 2. Pure integer similarity scoring and conservative threshold (Decision D1)

`PairSimilarity` (`similarity-1`) is a pure, symmetric function (`score(A, B) == score(B, A)` with byte-identical `canonicalJson()`) using integer arithmetic over six weighted signals summing to 100: employer identity (30), title/role (25), description fingerprint (20), location/work-mode (10), salary/contract overlap (10), and publication proximity (5).

- Missing evidence is explicitly `unknown` (0 points, never agreement).
- Automatic merging (`>= 90`) requires mandatory employer compatibility (exact or known alias) and must not involve an agency (`is_agency = true` or agency-token heuristic), which caps decisions at `review`.
- `75–89` proposes a `review` candidate; `< 75` stays `separate`.
- **Outcome of D1:** Because metadata-only boards lack shared description fingerprints, their maximum achievable score is 80; they stay separate in the review queue until confirmed rather than lowering the 90-point automatic threshold or re-weighting the table. Superseded in part by `similarity-2` (addendum below).

### 3. History-preserving merges, splits, overrides and lineage

- `dedup_candidates` stores unordered canonical pairs (`left_listing_id < right_listing_id`) keyed by `(pair, rule_version, input_hash)`. `Separate` pairs are not persisted.
- `dedup_overrides` stores `same` or `different` decisions with user, reason, timestamp and prior automatic evidence, using explicit `superseded_at` so audit history stays intact while keeping one active override per `(user, pair)`.
- `MergeClusters` locks both clusters in ascending UUID order, sets `removed_at` on absorbed current memberships before inserting new current rows on the survivor, closes the absorbed cluster with `merged_into_cluster_id` + `merged_at`, re-selects the representative (`RepresentativeSelector`), syncs cluster status (active while any member is active), and dispatches `ListingClustered` / `ClusterChanged` after commit.
- `SplitListing` gives a listing a new `manual-1` cluster and records an active `different` override against every remaining member of the original cluster so automation never re-merges them, even after new snapshots.
- Neither listings, snapshots, evaluations nor workflow events are ever deleted. `FollowListingCluster` and `ProjectFeed` keep `cluster_feed_items` at one row per vacancy with all active source links, removing absorbed cluster feed rows.

### 4. Workflow reconciliation on merge and split (Decision D2)

`ReconcileWorkflowOnClusterMerge` (implementing `ClusterWorkflowReconciler` in `Workflow\Application`, preserving Deptrac module boundaries) reconciles private workflow inside `MergeClusters`'s transaction:

- The 10-tag per-vacancy cap is checked across the union of tags first; any breach rejects the merge atomically.
- Notes and unique tags move to the survivor; the earliest follow-up date wins.
- When only one cluster has owner state, that cluster survives (`preferredSurvivor`); when both have owner state, the cluster with the more recent owner event survives (`dismissed` is never silently resurrected).
- Absorbed `user_job_state_events` stay untouched on the absorbed cluster; an immutable `origin='merge'` event is appended to the survivor (`old_status <> new_status OR origin = 'merge'`), and `ViewJobWorkflow` / `RestoreJobState` read across `ClusterDirectory::lineageClusterIds()`.
- On split, workflow remains on the original cluster and the split-off listing starts as `new`.

### 5. Source expansion and exit-gate scope (Decisions D3, D4, D5)

- **D3 (`pracuj_pl`):** Initially deferred (`reviewing`, `automated_access=false`, no adapter), then cleared by the owner on 2026-12-16 for personal low-volume use on public keyword list pages (`/praca/{keyword};kw`, `?pn=*`). Implemented under a `RESTRICTED` metadata-only policy (`enabled=false` by default, `store_description=false`, `third_party_ai=false`, no detail fetches, immediate stop on Cloudflare challenge/403) reading inline `__NEXT_DATA__` `groupedOffers`, and verified against `SourceExitGateTest` and `SourceIsolationTest`.
- **D4 (Playwright worker):** Not added. Per-source audit (`SourceExitGateTest`, `SourceIsolationTest`) confirms all five adapters (`just_join_it`, `no_fluff_jobs`, `bulldogjob`, `the_protocol`, `pracuj_pl`) read public XML sitemaps or HTML/embedded JSON over plain HTTP only.
- **D5 (Fixtures):** Cross-source tests use synthetic fixtures (`tests/Fixtures/CrossSource/`) and per-source fixtures (`tests/Fixtures/Sources/pracuj_pl/`) derived from sanitized schemas; zero live board requests occur.

## Consequences

### Positive

- Multi-board vacancies collapse into one feed row showing all active source links, while `feed:rebuild` remains idempotent after any sequence of merges and splits.
- Every merge proposal and cluster membership carries stored signal evidence (including explicit `unknown` markers) and is reversible via split.
- Manual `different` overrides permanently prevent re-merging across future snapshot changes.
- Measured on the test profile at 100,000 rows: 1,000 cross-source candidate lookups via `listing_blocking_keys` complete in ~1.25 s (budget 5.0 s), and feed query p95 remains well below the 500 ms budget with 20% multi-member clusters (`FeedQueryPerformanceTest`).

### Negative

- Without description fingerprints, cross-board duplicates on metadata-only sources rely on owner confirmation in `/duplicates`; automatic merging triggers only when description fingerprints are permitted and match.
- `blocking-1` and `similarity-1` rules do not use semantic embeddings, so radically reworded titles with different normalized tokens and unaliased employer names will not match without an employer alias or manual merge.
- Splitting a multi-member cluster marks the split listing `different` from every remaining member; re-joining them later requires clearing the override via `Same`.

## Alternatives considered

- **All-pairs comparison:** Rejected; quadratic cost violates the 100,000-listing scale target.
- **Embeddings / vector similarity or external fuzzy-string packages:** Rejected for MVP per [ADR-0002](0002-deterministic-core-optional-ai.md) and dependency constraints; normalized token overlap with integer arithmetic is deterministic, inspectable and zero-dependency.
- **Lowering the 90-point automatic threshold to 75–80 for metadata-only sources:** Rejected (D1); false-positive merges are harder to detect and undo than reviewing 75–89 candidates.
- **Re-pointing `user_job_state_events.cluster_id` on merge:** Rejected; mutating immutable timeline events would violate the database immutability trigger and audit history.

## Revisit when

- Real review-queue volume shows metadata-only pairs at score 80 have negligible false positives and the owner chooses to adjust `similarity_auto_threshold` or grant description-fingerprint permission.
- A source genuinely requires browser rendering (Playwright worker) or changes terms beyond metadata-only list/sitemap access.
- Stock size exceeds the 5.0 s / 1,000-lookup blocking budget or requires token-shingle / MinHash fingerprints.

## Addendum (2026-12-16 — Decision D3 / `FEAT-011`)

On 2026-12-16 the owner approved adding `pracuj_pl` for personal low-volume polling. Policy parity (`documentation/source-policies/pracuj_pl.yaml` and `BoardPolicyCatalog`), inline `__NEXT_DATA__` adapter (`App\Modules\Sources\Infrastructure\Adapters\PracujPl`), sanitized fixtures, parser/adapter/pipeline tests, and all five boards in `SourceExitGateTest` and `SourceIsolationTest` are now in place; `pracuj_pl` remains disabled (`enabled=false`) until explicitly switched on in `/operations/sources`.

## Addendum (2026-12-16 — `similarity-2` / `FEAT-905`)

Real data showed D1 costing more than it protected. Of 565 listings on five metadata-only boards, 23 same-employer, same-title groups spanned two or more boards; none was merged and only 2 pairs reached the review queue, because without a comparable salary or a publication date a pair scores 55–65. The feed showed these vacancies twice.

The owner decided that the same employer with an identical title merges automatically, with splitting as the correction.

- **Strong identity rule.** Same employer record, identical normalized title, no agency-like employer, no contradicting location/work mode or salary, and no differing seniority → `automatic`. The stored evidence carries `matchKind: strong_identity`, which the cluster and comparison pages show. A match by normalized name or alias is not enough.
- **Review bar for unknown descriptions.** The 75-point bar is applied to the 80 points still reachable (`score × 100 ≥ 75 × 80`). The scorer stays a pure integer function.
- **Cluster-level guard.** With many more automatic merges, a third listing could rejoin two that were split apart. `RealClusterAutoMerger` now refuses an automatic merge of clusters that hold a `different` pair.
- **Review queue.** It shows one row per pair: the newest scoring, and none once both listings share a vacancy.

**Trade-off.** Two genuinely different openings with one employer and one title in the same place will merge. The owner sees both source links on the vacancy and can split them, which records a permanent `different` override.

**Unchanged.** `blocking-1`, the signal weights, the 90-point automatic score threshold, the agency cap and employer compatibility.
