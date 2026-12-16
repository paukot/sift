# Delivery roadmap

## 1. Delivery strategy

Build vertical slices around the highest risks. Source permission and data quality are higher risks than UI polish or AI integration, so the first working slice proves one permitted source through to a basic feed.

Do not implement all five adapters in parallel before the canonical model and adapter contract are stable.

## 2. Realistic estimate

For one experienced developer using coding agents:

- useful one-source alpha: **3–5 focused weeks**;
- two- or three-source personal MVP: **7–11 focused weeks**;
- five-source, AI/Discord/analytics, operationally hardened release: **10–16 focused weeks** if access is permitted and source structures are tractable;
- part-time at 10–15 hours/week: roughly **4–8 months**.

These are planning ranges, not commitments. Source permission, browser challenges, and parser instability can add more time than application code. Waiting for an official access decision is outside engineering control.

## 3. Phase 0: feasibility and policy gate

**Duration:** 3–7 days plus external response time.

### Outcomes

- Review current terms and robots directives for all five boards.
- Contact boards about API/feed/partner access where useful.
- Record one policy version per source.
- Select the first approved simple source and one potentially difficult source for a later spike.
- Capture permitted, sanitized fixtures manually.
- Confirm whether descriptions may be stored and sent to Gemini.
- Decide deployment target and private-access model.

### Exit gate

At least one source has a documented permitted acquisition method. If none does, change the MVP to manual links, user-authorized emails/exports, and source-native alerts rather than building unauthorized scrapers.

## 4. Phase 1: repository and platform skeleton

**Duration:** 4–7 days.

### Work

- Bootstrap Laravel, Inertia React TypeScript, PostgreSQL, Redis, and Docker Compose.
- Create module folders and dependency rules.
- Add formatting, static analysis, fixture test infrastructure, and CI.
- Implement default tenant/user and private authentication suitable for deployment.
- Implement source registry, policy versions, policy gate, scheduler shell, run records, and source health page.
- Add structured logging, correlation IDs, and queue/Horizon setup.
- Add fake source, fake Gemini, and fake Discord adapters.
- Record exact dependency versions in ADR 0001.

### Exit gate

A fake source can run through scheduler and queue, and the operations UI shows a successful run without live internet access.

## 5. Phase 2: canonical ingestion vertical slice

**Duration:** 1–2 weeks.

### Work

- Implement the first permitted adapter.
- Implement discovery cursor and bounded detail jobs. Phase 1 runs discovery and every detail fetch inside one `PollSource` job and a retry restarts from the first page, which a source with a small request budget (for example 2 requests per minute) cannot finish. Persist the discovery cursor and dispatch detail fetches as bounded jobs on the `fetch` queue (docs/04, section 4.3) before the first real adapter is enabled.
- Add canonical listing, observation, snapshot, salary, taxonomy, and lifecycle storage.
- Add normalization dictionaries for Polish/English role, seniority, work-mode, contract, and initial technologies.
- Add raw artifact policy/retention behavior.
- Add quarantine and failure classification.
- Build a basic listing/snapshot inspection page.
- Implement adapter health metrics and circuit breaker.

### Exit gate

Repeated fixture/live-approved ingestion is idempotent. Unchanged listings create observations only; changed listings create snapshots; failed runs cannot mark listings removed.

**Phase 2 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase2ExitGateTest.php` and [ADR-0004](../adr/0004-ingestion-pipeline.md). Four real boards (`just_join_it`, `no_fluff_jobs`, `bulldogjob`, `the_protocol`) have full tested adapters under `RESTRICTED` metadata-only policies (all shipped `enabled: false` until owner activation), while `pracuj_pl` remains documented under `REVIEWING` (`public_list_pages_deferred`, no adapter). Tailscale reverse-proxy trust (`TRUSTED_PROXIES`), session defaults, and private operations UI routes are in place.

## 6. Phase 3: matching and personal feed

**Duration:** 1–2 weeks.

### Work

- Implement immutable preset versions and JSON Schema validation.
- Seed PHP/Laravel and Playwright/TypeScript templates.
- Implement eligibility, scoring, reason codes, and stable ordering.
- Implement preset preview and activation.
- Add exact source identity and initial cross-source cluster structure.
- Build feed filters, cluster detail, source links, and match explanation.
- Add user workflow, state timeline, notes, tags, bulk seen/dismiss, and follow-up date.

### Exit gate

Given the same snapshot and preset version, evaluation is deterministic. The user can explain every inclusion/exclusion and manage job state without Gemini.

**Phase 3 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase3ExitGateTest.php` and [ADR-0005](../adr/0005-matching-pipeline.md). Evaluation is a pure function with byte-identical results for one snapshot and preset version, stored once under a unique input hash. Every inclusion and exclusion is explained by stored reasons and evidence on the vacancy page. Job state, notes, tags, follow-up dates and bulk seen/dismiss work with Gemini switched off. On the test profile the feed p95 is about 6 ms at 100,000 rows and a preview over 100,000 current snapshots takes about 6.4 s (`FeedQueryPerformanceTest`, `PreviewPresetPerformanceTest`). Cross-source merging, reminders on follow-up dates and automatic recalculation after a dictionary change are deliberately not part of Phase 3.

## 7. Phase 4: deduplication and source expansion

**Duration:** 1–3 weeks per difficult source; simpler adapters may take days.

### Work

- Add blocking keys and conservative similarity rules.
- Add dedup candidate review, merge, split, and overrides.
- Add permitted sources one at a time behind the same contract.
- Stabilize source-specific rate limits and lifecycle behavior.
- Add the Playwright worker only for an approved source that demonstrably needs it.
- Add contract tests between Laravel and Playwright.
- Reassess taxonomy and salary edge cases from each source.

### Exit gate per source

The source passes policy, fixture, parser, idempotency, lifecycle, rate-limit, kill-switch, and health criteria. One source failure remains isolated.

### Scope option

A strong MVP can ship with two or three reliable sources. Five nominal adapters that fail or violate policy are worse than fewer trustworthy sources.

**Phase 4 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase4ExitGateTest.php`, `tests/Feature/Sources/SourceExitGateTest.php`, `tests/Feature/Sources/SourceIsolationTest.php`, and [ADR-0006](../adr/0006-deduplication-and-source-expansion.md). Cross-source blocking (`blocking-1`) generates bounded candidates without all-pairs scans (~1.25 s for 1,000 lookups at 100,000 listings), and pure integer similarity scoring (`similarity-1`) keeps metadata-only pairs (max score 80) in the `/duplicates` review queue while preserving the 90-point automatic threshold and employer-compatibility / agency gates. Confirming merges clusters without deleting listings, snapshots, evaluations, or immutable workflow events (reconciling owner state, notes, tags, earliest follow-up, and `merge` timeline lineage), while splitting restores separate vacancies and records a permanent `DIFFERENT` override that blocks future auto-merges across new snapshots. All five implemented adapters (`just_join_it`, `no_fluff_jobs`, `bulldogjob`, `the_protocol`, and `pracuj_pl` following owner D3 approval in `FEAT-011`) pass the per-source exit gate and failure isolation over plain HTTP fixtures without a Playwright worker and stay disabled by default until explicitly enabled in Operations.

## 8. Phase 5: Discord notifications

**Duration:** 4–7 days.

### Work

- Create Discord bot and account-linking/verification flow.
- Implement notification rules, outbox, attempts, rate limits, quiet hours, and digests.
- Build deterministic message rendering.
- Add channel webhook fallback.
- Add test notification and delivery diagnostics.

### Exit gate

A qualifying cluster creates at most one message per idempotency key. Re-ingestion does not resend it. DM-disabled users receive a visible permanent failure and can configure a fallback.

**Phase 5 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase5ExitGateTest.php`, `tests/Feature/Notifications/NotificationPipelineTest.php`, `tests/Feature/Notifications/DiscordTransportsTest.php`, `tests/Feature/Notifications/NotificationsPagesTest.php`, and [ADR-0007](../adr/0007-discord-notifications.md). Matching (`EvaluateSnapshots`, `ProjectFeed`) enqueues cluster-level `new_match` and `material_change` outbox items atomically inside PostgreSQL transactions keyed by `(user, channel, cluster, preset_version, event_type, event_version)`, while `RecordSourceRunOutcome` emits separate `source_health` warnings when a circuit breaker opens. `DiscordMessageRenderer` produces deterministic Markdown-escaped messages with all active source links and zero private notes, `DiscordHttpClient` isolates outbound HTTPS Discord requests (`DiscordBotDmTransport`, `DiscordWebhookTransport`) alongside an in-memory local fake transport (`FakeChannelDeliveryTransport`), and the `/notifications` UI provides Discord DM verification, explicit webhook fallback configuration, rule controls (quiet hours in `Europe/Warsaw`, hourly/daily caps, material-change cooldowns, hourly/daily digests), test delivery, and delivery diagnostics without exposing tokens or webhook URLs.

## 9. Phase 6: Gemini summaries

**Duration:** 4–7 days.

### Work

- Confirm AI permission by source.
- Define prompt and structured output schema.
- Implement provider interface, Gemini adapter, validation, evidence checking, caching, and budgets.
- Add input minimization and personal-data stripping.
- Add summary UI with provenance and uncertainty.
- Add invalidation on relevant snapshot change or content deletion.

### Exit gate

Invalid schema output never appears as valid. Disabling Gemini changes no eligibility, score, deduplication, or core feed behavior.

**Phase 6 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase6ExitGateTest.php`, `tests/Feature/Summaries/`, `tests/Unit/Summaries/`, and [ADR-0008](../adr/0008-gemini-summaries.md). Feed vacancies are summarized through a Gemini adapter (or the local fake) with minimized labeled input, schema and evidence validation, a PostgreSQL cache and daily budget, and invalidation on snapshot change, text purge and permission revocation. The `/summaries` page holds the owner's switch, off by default, and shows usage and why each source is refused. **No real source currently permits AI** (`store_description` and `third_party_ai` are `false` on all five), so the first work item, confirming AI permission by source, is open with the owner: until a policy changes, nothing from a real board is sent. The adapter is verified against faked HTTP only, not against the live Gemini API.

## 10. Phase 7: market analytics

**Duration:** 1–2 weeks.

### Work

- Create versioned daily fact builders and rebuild command.
- Build overview, role/skill, salary, location/work-mode, source overlap, and personal funnel dashboards.
- Add raw-versus-deduplicated count switch.
- Show source-health gaps and data-quality indicators.
- Add CSV/JSON exports that respect source policy.
- Optionally add market narratives from precomputed facts.

### Exit gate

Sample fact rows reconcile to snapshot queries. Salary charts separate incompatible contexts and every chart shows filters, sample size, basis, refresh time, and source health.

**Phase 7 outcome (completed):** Exit gate satisfied and verified by `tests/Feature/Phase7ExitGateTest.php`, `tests/Feature/Analytics/`, `tests/Unit/Analytics/`, and [ADR-0009](../adr/0009-market-analytics.md). `/analytics` has seven dashboards (overview, roles and skills, salary, location, source coverage, personal funnel, data quality) from daily facts built from snapshot and lifecycle history, with a vacancy/listing switch, marked source gaps, and CSV/JSON exports of charts, the feed and presets. The optional market narratives are not built, and latency at the 100,000-listing target is left to Phase 8.

## 11. Phase 8: hardening and release

**Duration:** 1–2 weeks.

### Work

- Security and privacy review.
- Retention/purge jobs and source-revocation workflow.
- Backup and restore rehearsal.
- Load tests at the 100,000-listing target.
- Source circuit-breaker and parser-regression drills.
- Queue/notification duplicate-failure drills.
- Accessibility pass.
- Deployment automation, rollback, and runbooks.
- Documentation reconciliation against the implemented system.

### Exit gate

All MVP acceptance criteria in `12-acceptance-criteria.md` are either verified or explicitly deferred with owner approval.

**Phase 8 outcome (completed):** Exit gate satisfied on 2026-12-16. The work items are built and verified by `tests/Feature/Phase8ExitGateTest.php`, `tests/Feature/Operations/`, `tests/Feature/Security/`, `tests/Feature/Analytics/DashboardPerformanceTest.php` and [ADR-0010](../adr/0010-hardening-and-release.md): retention and revocation, encrypted backups with a rehearsed restore, security headers, a release preflight and `composer deploy`, [runbooks](../runbooks.md), and load tests at 100,000 listings. The deployment script has not been rehearsed, and the accessibility pass had no screen reader or full keyboard walkthrough. The owner approved deferring four acceptance items, listed in the [release report](../release-report.md): HTTPS for a network deployment, cross-user isolation before multi-user use, and the latency targets for new listings and alerts.

## 12. Suggested issue/epic structure

1. `EPIC source-policy-and-registry`
2. `EPIC canonical-ingestion`
3. `EPIC taxonomy-and-normalization`
4. `EPIC matching-and-presets`
5. `EPIC feed-and-workflow`
6. `EPIC deduplication`
7. one epic per source adapter
8. `EPIC discord-notifications`
9. `EPIC gemini-enrichment`
10. `EPIC market-analytics`
11. `EPIC operations-and-retention`

Each issue should state:

- user outcome;
- in/out of scope;
- modules/files allowed to change;
- relevant policy and architecture constraints;
- input/output contract;
- migration impact;
- acceptance examples;
- validation commands;
- rollback or feature flag.

## 13. Prioritization

### Must have

- permitted acquisition and source kill switch;
- canonical model/history;
- PHP/Laravel preset and generic preset editing;
- deterministic matching/explanations;
- feed/filter/workflow;
- exact deduplication plus safe clustering;
- source health;
- Discord alert or channel fallback;
- basic market facts;
- backups and retention.

### Should have

- Playwright/TypeScript preset template;
- material-change alerts;
- manual merge/split;
- daily digest;
- Gemini summaries;
- technology and salary trend dashboards.

### Could have

- saved views;
- browser extension/manual capture helper;
- email-alert import;
- AI market narrative;
- advanced skill co-occurrence;
- multi-user support.

### Will not have in MVP

- auto-apply;
- CAPTCHA bypass;
- public API;
- mobile app;
- ML recommendations;
- tax-equivalent salary model;
- data warehouse.

## 14. Risk register

| Risk | Probability | Impact | Response |
|---|---|---|---|
| Source automation not permitted | High | Critical | Policy gate; official contact; manual/email fallback |
| Markup/API changes | High | High | Fixtures, adapter isolation, health metrics, circuit breaker |
| Anti-bot challenge | Medium/high | High | Stop; do not evade; reduce scope or seek access |
| False duplicate merge | Medium | High | Conservative thresholds, review band, manual split |
| Salary comparison misleading | High | High | Preserve context; compatible groups only |
| Mass removal after outage | Medium | High | Successful-run counters and health-aware lifecycle |
| Too many noisy alerts | Medium | Medium | Thresholds, digest, cooldown, dedup outbox |
| Gemini hallucination/quota | Medium | Medium | Structured evidence, optional queue, budgets |
| Scope growth into public product | Medium | High | Explicit MVP boundary and ADR review |
| Mixed PHP/TS complexity | Medium | Medium | One narrow Playwright contract; core remains Laravel |

## 15. First backlog after documentation

1. Perform the terms/access review and update source statuses.
2. Choose the first adapter from approved sources.
3. Bootstrap the repository from Phase 1.
4. Implement source policy gate before any live collector.
5. Implement canonical identity/observation/snapshot schema.
6. Build a fake adapter and one real permitted adapter.
7. Add PHP/Laravel preset and deterministic matcher.
8. Ship the basic feed before adding Gemini.
