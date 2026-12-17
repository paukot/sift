# ADR-0004: Canonical ingestion pipeline

- Status: Accepted
- Date: 2026-12-15

## Context

Phase 2 replaces the single-job stub from Phase 1 with real policy-gated acquisition, durable fetch scheduling, taxonomy mapping, versioned immutable snapshots, change events, quarantine, listing lifecycle progression, and failure isolation across Polish IT job boards. Real boards permit at most 2 requests per minute (`max_concurrency: 1`) during working hours (`Mon-Fri 08:00-18:00 Europe/Warsaw`) and publish heterogeneous formats (sitemaps, JSON-LD, SSR HTML lists, Next.js `__NEXT_DATA__`), so a naive loop over an entire board inside one queued job would fail timeouts, burn retries on rate limits, or corrupt lifecycle state on partial outages.

## Decision

### 1. Polling window in policy

Effective-dated `source_policies` carry an optional `PollingWindow` (`timezone`, ISO weekdays, inclusive `start`, exclusive `end`). `sources:schedule`, `RunSourcePoll`, `FetchListingDetail`, and `sources:probe` all consult it before contacting any host. Outside the window, runs finish as `cancelled` with zero outbound requests and zero health/lifecycle penalties.

### 2. Durable cursor and bounded fetch-task backlog

- `source_cursors` persists an optimistic-locked (`version`) opaque `position`, `pages_fetched`, `run_id`, and `completed` flag in the same PostgreSQL transaction as each committed discovery page. A rate-limited or retried run resumes from its next page rather than restarting from page 1.
- Two-stage sources record open discovery work in `ingestion_fetch_tasks` (`pending`, `running`, `done`, `failed`, `skipped`, plus `activated_at` and `not_before`). A run activates at most `max_fetches_per_run` new or stale (`recheck_after_days`) tasks and dispatches them cleanly on the `fetch` queue; stale `running` tasks and missed `pending` tasks are recovered by scheduled maintenance commands (`ingestion:dispatch-pending-fetches`, `ingestion:finalize-stuck-runs`).
- Amended 2026-12: within a priority the backlog is served by **relevance**, then the board's `lastmod` (newest first), then the oldest check. Relevance (0–100, `relevance-1`) is scored once per reference when its task is scheduled, from cheap signals the list already shows (title, technologies, seniority, category) against every active preset: a title phrase 50, a known skill 30, a wanted seniority 20, an excluded title phrase −40, the best preset wins. With no active preset every task scores 0 and the order is the old one. A NEW reference below `min_relevance_for_new` (default 0, off) is not fetched; a tracked one always is. Scores are not recalculated when presets change. The default `max_fetches_per_run` is 120 (was 40): at a policy rate of 6 a minute that is about 20 minutes of fetching in a run that recurs every 2–4 hours.

### 3. Inline list vs two-stage detail adapters

`SourceCapabilities::$requiresDetailFetch` lets each board choose the lightest compliant path:

- **Inline list adapters** (`no_fluff_jobs`, `bulldogjob`) parse structured cards or `props.pageProps.jobs` directly inside `discover()` and commit snapshots in the discovery transaction with zero follow-up detail requests.
- **Two-stage sitemap + detail adapters** (`just_join_it`, `the_protocol`) walk XML sitemap indexes/parts first, scope entries before detail fetching (category slug or keyword allowlist), and enqueue bounded public offer-page fetches only for new or recheck-due active offers.
- Amended 2026-12: Just Join IT lists one offer once per city. Sitemap entries whose slugs differ only in the city, in distinct cities, with `lastmod` within 15 minutes of each other, are one offer: the first is fetched, the others are recorded as out-of-scope sightings with a `variant_of` hint, so they are never fetched and never removed while listed.

### 4. List-scoped lifecycle thresholds

`LifecycleThresholdsResolver` applies defaults (`stale_after: 2`, `removed_after: 4`) for full-catalog sitemaps and looser per-source thresholds (`3` / `6`) for capped category/skill list crawls (`no_fluff_jobs`, `bulldogjob`) whose paginated tail can shift transiently. `missing_run_count` advances only on **complete, non-truncated, non-failed** runs and resets cleanly upon reappearance (`Removed -> Active`).

### 5. Quarantine, circuit breaker, and raw artifact minimization

- Per-listing validation failures (`InvalidDomainData`) and isolated parse failures record rows in `quarantined_records` without aborting valid siblings in the same run.
- `CircuitState` (`closed -> open -> half_open`) trips on `AccessBlocked` (401/403/429/CAPTCHA challenge), consecutive failed runs, systemic parse-failure ratios (`>= 50%` over at least 5 items or 3 consecutive runs), or consecutive empty discoveries (`2` runs), backed by exponential cooldown (`900s` up to `86400s`).
- Default policies enforce `raw_body_days: 0`, `store_description: false`, and `third_party_ai: false`. Parsers compute normalized SHA-256 `description_hash` digests in memory and discard prose before building `ListingCandidate`.

### 6. Per-source response caps and HTTP guard status

Each adapter declares `maxResponseBytes` (`8 MiB` for Just Join IT, `4 MiB` for No Fluff Jobs / Bulldogjob / the:protocol) capped below `hard_max_response_bytes` (`10 MiB`). `SitemapParser` (in shared `Sources\Infrastructure\Parsing`) streams XML via `XMLReader` (`LIBXML_NONET`) and rejects `DOCTYPE`/`ENTITY` declarations and oversized URL counts before loading DOM trees. As noted in [ADR-0003](0003-policy-gated-source-adapters.md), `PolicyEnforcingHttpClient` validates DNS per hop, checks `Content-Length` in `on_headers`, and verifies body length on completion; a streaming download abort sink (and socket pinning via `CURLOPT_RESOLVE`) remains deferred until any untrusted host is approved.

### 7. No Playwright worker in Phase 2

All four implemented adapters work reliably via plain policy-gated HTTP against public sitemaps, JSON-LD, SSR markup, and `__NEXT_DATA__`. `pracuj_pl` stays `REVIEWING` and deferred (`public_list_pages_deferred`), keeping browser containers, sandboxing, and Chromium patching out of Phase 2 scope.

## Consequences

### Positive

- Repeated runs are idempotent (`ListingSnapshot` writes only on business content-hash changes; version bumps alone do not multiply snapshots).
- Partial outages, rate limits, and closed polling windows never cause false listing removals or duplicate queue storms.
- Source-specific parsing choices are completely isolated behind `SourceAdapter`; `Ingestion` and `Listings` contain zero board names or CSS/XPath/JSON logic.

### Negative

- `recheck_after_days` delays detection of salary edits on two-stage sitemap sources compared to inline boards.
- Truncated high-volume runs protect lifecycle integrity at the cost of deferring tail updates until subsequent passes.

## Personal-use assumptions and prerequisites for public release

Phase 2 assumes single-admin private deployment over Tailscale, admin-attested `RESTRICTED` metadata-only policies (`enabled: false` by default), and loopback trusted proxies (`127.0.0.1,::1`). Before any multi-user or public deployment, Sift would require:

1. Written permission or commercial/API agreements for every enabled source.
2. Multi-tenant data ownership enforcement, per-user authorization policies, and non-loopback rate limiting.
3. Socket-level IP pinning (`CURLOPT_RESOLVE`) and hard mid-stream response byte aborts inside the HTTP client.
4. Independent security review, secret rotation workflows, and automated backup verification.

## Revisit when

- A target board launches a documented public developer API or official partner feed.
- A deferred board (`pracuj_pl`) obtains confirmed metadata-only terms clearance or demonstrably requires a sandboxed Playwright worker.
