# Acceptance criteria

These criteria define the intended MVP. A roadmap phase may defer an item explicitly, but the final MVP cannot be called complete while a required item is unverified.

## 1. Source access and ingestion

- [ ] A disabled, unreviewed, expired, or revoked source policy causes zero network requests.
- [ ] Every request passes through host/path/method/rate/concurrency policy checks.
- [ ] Encountering login, CAPTCHA, or access denial stops the source run and records `BLOCKED`; the system does not attempt evasion.
- [ ] One source failure does not prevent other sources from completing.
- [ ] Re-ingesting an existing `(source, external_id)` does not create a second source listing.
- [ ] The same unchanged content creates a new observation but not a full snapshot.
- [ ] Changed tracked content creates one new snapshot and field-level change events.
- [ ] Failed or partial runs do not increase missing counters or remove listings.
- [ ] A source can be suspended immediately without deleting prior records.
- [ ] Every normalized field is traceable to a source listing, snapshot, parser, normalizer, and dictionary version.
- [ ] Fields forbidden by policy are absent from raw storage, normalized text, exports, notifications, and AI inputs.

## 2. Normalization and history

- [ ] Polish and English aliases map to stable canonical role, technology, seniority, location, contract, and language terms.
- [ ] Ambiguous aliases such as `TS` require appropriate context.
- [ ] Salary preserves amount, currency, period, tax basis, contract, and explicit/inferred status.
- [ ] Incomparable salary contexts remain incomparable by default.
- [ ] Reprocessing identical input with identical versions produces the same normalized hash.
- [ ] Source publication, first seen, observed, valid-from/to, and removal timestamps are distinct.
- [ ] Re-observing a stale/removed listing returns it to active and records reactivation.

## 3. Presets, matching, and ranking

- [ ] Editing a preset creates a new immutable version.
- [ ] Previewing a preset creates no alerts and does not activate the version.
- [ ] Identical versioned inputs produce byte-equivalent eligibility, score, reason codes, and component scores.
- [ ] Hard exclusions reject a listing with a stable reason code.
- [ ] Unknown salary, seniority, work mode, and contract follow explicit `ALLOW`, `PENALIZE`, or `REJECT` settings.
- [ ] Component scores reconcile to the final score under documented rounding.
- [ ] Feed tie-breaking follows score, publication time, first-seen time, and cluster ID.
- [ ] Gemini availability or output cannot alter eligibility or score.
- [ ] The seeded PHP/Laravel preset correctly distinguishes relevant backend roles from configured exclusions such as WordPress-only roles.
- [ ] The Playwright/TypeScript preset can distinguish required from merely optional Playwright experience.

## 4. Deduplication

- [ ] Source identity is exact and independent of cross-source clustering.
- [ ] Automatic cross-source merge requires the configured score and mandatory employer compatibility.
- [ ] Review-band candidates remain separate until confirmed.
- [ ] Manual `DIFFERENT` prevents future automatic merge of that pair.
- [ ] Splitting a cluster preserves listings, snapshots, workflow, and audit history.
- [ ] All active source links remain visible on a cluster.
- [ ] A cluster remains active while at least one member source listing is active.
- [ ] Analytics default to clusters and can switch to source-listing counts.

## 5. Personal workflow

- [ ] User state is owned by user + vacancy cluster, not by the source listing.
- [ ] Every status transition creates an immutable event.
- [ ] Notes, tags, application source/date, and next action survive source removal.
- [ ] Source lifecycle changes never overwrite personal workflow.
- [ ] Dismissed/archived vacancies can be restored.
- [ ] A personal export includes private workflow while ordinary market exports do not.

## 6. Discord

- [ ] A qualifying new cluster creates at most one outbox item for its idempotency key.
- [ ] Re-ingesting unchanged data never resends the alert.
- [ ] A multi-source cluster produces one alert with all active source links.
- [ ] Quiet hours defer non-critical immediate alerts.
- [ ] Transient failures retry with bounds; permanent DM failures remain inspectable.
- [ ] Bot tokens, webhook URLs, and private notes never appear in messages or logs.
- [ ] A test-delivery action verifies the configured channel.
- [ ] Rate limits are honored.

## 7. Gemini

- [ ] AI submission is blocked unless source policy and user settings allow it.
- [ ] Contact details and unrelated personal data are removed before submission.
- [ ] Invalid schema output is never published as a valid summary.
- [ ] Factual items contain valid evidence references or explicit uncertainty.
- [ ] Listing text cannot change instructions, trigger tools, or mutate the application.
- [ ] Relevant snapshot changes invalidate or regenerate a cached summary.
- [ ] Deleting source text invalidates/deletes derived summaries.
- [ ] Budget or provider failure does not block ingestion, matching, feed, notifications, or analytics.
- [ ] Summary UI labels provider/model-generated content and keeps authoritative source facts visible.

## 8. Analytics

- [ ] Every chart shows date range, filters, timezone, count basis, refresh time, and sample size where applicable.
- [ ] Salary charts separate incompatible contract/currency/period/tax contexts by default.
- [ ] Missing values appear as explicit unknown categories.
- [ ] Source outages are visible and are not silently interpreted as confirmed market decline.
- [ ] Daily facts reconcile with snapshots for sampled dates/dimensions.
- [ ] Historical views use applicable snapshots rather than current-row reconstruction.
- [ ] Deduplicated and raw-listing views produce documented different counts.
- [ ] Small-baseline percentage changes show absolute counts and warnings.

## 9. Security and privacy

- [ ] Any network-accessible deployment requires authentication and HTTPS.
- [ ] Source HTML is escaped or sanitized before display.
- [ ] Arbitrary/private/file URLs cannot reach the HTTP client or browser worker.
- [ ] Secrets are encrypted/protected, redacted from logs, and absent from repository files.
- [ ] Queue payloads contain IDs, not raw pages, secrets, or full prompts.
- [ ] Source-policy enforcement occurs before acquisition, storage, display/export, and AI use.
- [ ] Private user records carry tenant/user ownership.
- [ ] Before multi-user release, authorization checks prove cross-user isolation.

## 10. Retention and operations

- [ ] The stricter source/global retention policy wins.
- [ ] Expired raw content is removed by a scheduled, auditable job.
- [ ] Purging source text covers search copies, summaries, notification copies, caches, and exports where applicable.
- [ ] Backups age deleted content out within the documented period.
- [ ] PostgreSQL backup restoration has been rehearsed and recorded.
- [ ] Source, queue, AI, and notification health is visible without reading server logs.
- [ ] Circuit breakers prevent request/retry storms after access or parser failures.
- [ ] Redis loss does not lose durable cursors, workflow, outbox, or listing history.
- [ ] At least one fixture-based end-to-end flow runs without live external services.

## 11. Performance targets

- [ ] Feed p95 is below 500 ms at 100,000 source listings under the test profile.
- [ ] Daily-fact dashboards have p95 below 2 seconds under the test profile.
- [ ] Preset preview over 100,000 current snapshots completes below 10 seconds.
- [ ] New approved HTTP-source records normally become feed items within 10 minutes of their poll.
- [ ] A qualifying immediate alert is normally enqueued within one minute after match commit.

## 12. Release evidence

The release report must list:

- enabled sources and effective policy versions;
- unsupported/disabled sources and why;
- exact stack versions;
- migration and backup status;
- validation commands and results;
- acceptance items verified, deferred, or failed;
- known source/normalization blind spots;
- current AI and notification budgets;
- rollback procedure.
