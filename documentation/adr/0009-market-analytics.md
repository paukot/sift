# ADR-0009: Daily analytics facts computed from snapshot history

- Status: Accepted
- Date: 2026-12-16

## Context

Phase 7 adds the dashboards of docs/08. Their figures must reconcile to source history, keep count bases apart, never combine incompatible salary contexts, and show what each chart is measured from. Facts must be rebuildable, because deduplication merges and splits change what one vacancy is.

## Decision

### 1. Facts are derived, disposable and versioned

`daily_market_facts`, `daily_term_facts`, `daily_salary_facts` and `daily_source_health` are built per day by SQL from listings, snapshots, lifecycle events, cluster membership and ingestion runs. A day is replaced as a whole under an advisory lock. `analytics_days` records when a day was built and under which `FactsVersion`; days of another version are not shown and are built again. `analytics:build` (hourly) queues today, yesterday and any day never built; `analytics:rebuild` recalculates a range.

### 2. Counting rules

- A day is a calendar day in `sift.analytics.timezone` (default `Europe/Warsaw`).
- A listing is live on a day when its last status change before the day ended is not `removed`; `stale` still counts as live.
- Its content is the newest snapshot valid before the day ended, so a later change never rewrites an earlier day.
- A vacancy is the listings **currently** clustered together. A merge or split is a correction of which postings were the same vacancy, so a rebuild applies it to past days.
- A vacancy takes role, seniority, work mode, location and technologies from one listing: a live one, then the cluster's representative, then the earliest seen. Its salary comes from the first live one that states one.
- Rows are kept per source and for `all`, for both count bases, so a filtered view is a plain sum and a vacancy on two boards is counted once in `all`.

### 3. Salaries

Only stated ranges, one distribution per contract, currency, period and tax basis. Nothing is converted. Quartiles are of range midpoints; minimum and maximum are the outermost stated ends. Ranges are stored with their counts, not as precomputed medians, so any filter gives an exact figure.

### 4. One shape for every chart

A dashboard is a list of tables, some of them also drawn (ECharts). The page adds one context line to each (range, timezone, count basis, filters, sources and their gaps, refresh time, aggregation version) and each carries its own sample size, so no chart can omit them. The table is what is drawn, read by screen readers and exported.

### 5. The personal funnel is read live

The funnel is the owner's cumulative history under each preset's active version. It is small, private and always current, so it is queried from evaluations and workflow events instead of a `daily_preset_funnel` table.

### 6. Exports

Chart tables (CSV/JSON), the filtered feed (CSV/JSON) and a preset's configuration (JSON). The feed export applies each source's metadata permissions, carries no description, raw content or note, and leaves out sources whose policy is suspended or revoked. CSV cells that a spreadsheet would run as a formula are neutralized.

## Consequences

- A merge, split, late snapshot or rule change older than yesterday shows only after `analytics:rebuild`.
- History is only what the app observed: a source gap is marked on the charts, and a fall on such a day is not evidence of a market decline.
- Build time and dashboard latency at the 100,000-listing target are not yet measured; that belongs to Phase 8 load tests.

## Alternatives considered

- **Querying snapshots on every page view:** no staleness, but every dashboard repeats the history logic and slows with history.
- **One wide fact per listing and day:** every filter and median would be trivial, at tens of millions of rows a year at the target size.
- **Membership as of each past day:** would keep vacancies that were later found to be one and the same counted twice.

## Not included

AI market narratives (optional in docs/10), exchange-rate conversion, listing-duration estimates and AI-summary coverage.

## Revisit when

Rebuilding becomes slow, a second user needs their own funnel history, or listing content retention starts deleting snapshots that past days were built from.
