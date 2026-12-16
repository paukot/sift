# Product vision, scope, and requirements

## 1. Product statement

Polish IT Job Radar is a personal decision-support system for finding relevant IT work and understanding the Polish IT hiring market. It combines permitted job-board data into one feed, explains why each vacancy is relevant, tracks personal decisions and applications, and builds a historical dataset for market analysis.

The product has two connected modes:

1. **Job search:** find high-value vacancies quickly and avoid repeatedly reviewing the same or unsuitable offer.
2. **Market research:** measure demand, salary disclosure, technologies, work modes, contract types, locations, and source overlap over time.

The initial user is the owner. The domain model still separates shared market data from private user data so that multi-user support does not require a redesign.

## 2. Goals

### Personal workflow goals

- Show relevant new jobs from all enabled sources in one feed.
- Explain each match with explicit rules and evidence.
- Notify the user quickly without sending duplicate or low-quality alerts.
- Track `new`, `seen`, `saved`, `shortlisted`, `applied`, `interviewing`, `offer`, `rejected`, `withdrawn`, `dismissed`, and `archived` states.
- Preserve notes, tags, follow-up dates, and the source used to apply.
- Show material changes such as salary, required office days, skills, or listing closure.

### Market-analysis goals

- Count deduplicated vacancies rather than blindly counting board postings.
- Measure new, active, removed, and reactivated vacancies over time.
- Analyze technology demand and co-occurrence.
- Compare salary distributions only within compatible contexts.
- Measure remote/hybrid/office, contract, seniority, location, and employer trends.
- Expose data quality and source outages so missing data is not presented as a market decline.

### Engineering goals

- Make each source independently replaceable and disableable.
- Keep ingestion idempotent, observable, and safe to retry.
- Keep deterministic functionality available when Redis, Gemini, Discord, or one source is unavailable.
- Make modules and contracts explicit enough for AI coding agents to work on bounded tasks.

## 3. Non-goals for the first release

- Automated applications, CV submission, or recruiter messaging.
- LinkedIn ingestion.
- CAPTCHA solving, proxy rotation, login automation, or anti-bot evasion.
- Reusing undocumented private APIs when the site disallows that path.
- Public signup or teams. (A second personal account with a fixed member role was added after the MVP, [ADR-0012](../adr/0012-multiple-personal-accounts.md).)
- Native mobile applications.
- AI deciding eligibility, score, duplicate identity, or salary facts.
- Predictive “chance of getting hired” models.
- Tax-accurate B2B versus employment compensation conversion.
- A public data resale or republishing service.
- Real-time streaming. Source polling is sufficient.

## 4. Users and future roles

### Owner, MVP

Configures sources and presets, reviews matches, manages applications, receives alerts, and inspects analytics and source health.

### Administrator, future

Manages source policies, adapters, retention, taxonomy, failed records, secrets, and compliance reviews.

### Additional user, future

Owns private presets, workflow, notes, and notification channels while consuming shared, permitted market data.

## 5. Main journeys

### 5.1 Create a role preset

1. Choose a template such as PHP/Laravel or Playwright/TypeScript.
2. Define hard rules: role, excluded titles, seniority, work mode, location, contract, salary, and languages.
3. Define preferred and excluded technologies.
4. Select how unknown fields behave: allow, penalize, or reject.
5. Preview the preset against existing vacancies.
6. Review explanations and tune weights.
7. Activate a new immutable preset version and its notification threshold.

### 5.2 Review the feed

The feed defaults to active, eligible, not-dismissed vacancy clusters. Each card shows:

- title and employer;
- score and matched presets;
- deterministic reasons for the score;
- salary with currency, period, tax basis, and contract;
- work mode, location, seniority, and contract type;
- required and optional technologies;
- freshness, source coverage, and material-change indicator;
- optional AI summary, clearly labeled;
- actions: seen, save, shortlist, dismiss, apply, note, tag, or open source.

Filters include source, preset, score, user state, role, technology, employer, seniority, location, remote mode, contract, salary disclosure, publication/first-seen date, and “changed since last view.”

### 5.3 Receive an alert

1. A new or materially changed normalized snapshot is committed.
2. The deterministic matcher evaluates active presets.
3. Deduplication assigns the listing to a vacancy cluster.
4. A cluster above the threshold creates one outbox record.
5. Quiet hours, cooldown, and prior delivery suppress unwanted messages.
6. Discord receives a concise alert with source links and match reasons.
7. Delivery state and errors remain visible in the app.

### 5.4 Track an application

The user marks the cluster as applied, records the source, date, notes, and next action. Listing disappearance or source failure never removes the personal record. A status timeline provides an audit trail.

### 5.5 Analyze the market

The user selects a date range and compatible dimensions. Every chart shows its filters, count basis, sample size, refresh time, and source-health warnings. The user can switch between deduplicated vacancies and raw source listings.

## 6. Functional areas

### Source registry and collection

- One policy and adapter configuration per source.
- Enabled/disabled and emergency stop controls.
- Acquisition method, schedule, rate/concurrency limits, and retention settings.
- Terms and robots review dates.
- Discovery cursor and incremental polling.
- Run history, health status, request counts, parse failures, and quarantined records.
- Stop automatically on access denial, CAPTCHA, or unexpected authentication requirement.

### Normalization

- Canonical roles, technologies, seniority, locations, work modes, contracts, and languages.
- Polish and English aliases with versioned dictionaries.
- Multiple salary ranges per listing, each preserving its own context.
- Field-level confidence, warnings, source evidence, and adapter version.
- Original source-specific attributes where retention is permitted.

### Presets and matching

- Versioned presets with templates, import/export, duplication, and preview.
- Hard eligibility followed by weighted ranking.
- Stable reason codes and evidence.
- Re-evaluation when a relevant snapshot, preset, dictionary, exchange rate, or matcher version changes.
- AI output excluded from all matching inputs.

### Deduplication

- Exact source identity.
- Conservative cross-source clustering.
- Suggested merges for ambiguous candidates.
- Manual merge/split and “never merge this pair” overrides.
- Representative listing selection without deleting member listings.

### History

- Lightweight observation for every successful check.
- Full snapshot only when tracked content changes.
- Field-level change events.
- Separate source publication, first-seen, observation, and inferred removal times.
- Reopening when a removed listing reappears.

### Personal workflow

- State, event history, notes, tags, application source, dates, and reminders.
- Bulk mark as seen/dismissed.
- Saved views.
- CSV/JSON export of personal data and presets.

### AI enrichment

- Optional Gemini structured summary with evidence.
- Cost/request budgets and input-hash caching.
- Source-specific third-party processing gate.
- Prompt/model/schema provenance.
- Failure isolation and visible uncertainty.

### Notifications

- Immediate Discord alert and scheduled digest.
- Quiet hours and per-preset thresholds.
- Idempotent outbox and delivery history.
- Material-change and source-health alerts.
- Test-delivery action.

### Analytics

- Vacancy volume, technology demand, salary, work mode, contract, location, source overlap, and personal funnel.
- Daily facts and versioned aggregation logic.
- Source-health overlays and explicit unknown categories.

## 7. Quality attributes

### Reliability

- One broken source cannot block the other sources.
- Jobs can be retried without duplicate listings, snapshots, matches, or notifications.
- The scheduler enqueues work; it does not perform long collection synchronously.
- Durable workflow and cursor state lives in PostgreSQL.

### Performance targets for personal use

- Feed p95 below 500 ms for 100,000 source listings.
- Dashboard p95 below 2 seconds when reading daily fact tables.
- New HTTP-acquired match visible within 10 minutes of a permitted poll.
- Alert enqueued within one minute after matching, excluding digest and quiet-hour delay.
- Preset preview over 100,000 current snapshots below 10 seconds.

### Accessibility and localization

- Keyboard-accessible feed and controls.
- WCAG 2.2 AA as the target.
- Polish and English source content supported from the beginning.
- UI may start in English, but labels and taxonomies must be translation-ready.
- Store timestamps in UTC and display them in the user’s configured Europe/Warsaw timezone.

## 8. Product success measures

- Median time from first permitted source observation to alert.
- Percentage of alerts opened, saved, dismissed, or applied to.
- Duplicate alerts per vacancy, target zero.
- Percentage of feed items with an explanation and traceable evidence, target 100%.
- Source freshness and parser success rate.
- Percentage of salary records with complete amount/currency/period/tax/contract context.
- User funnel from eligible to applied.
- Time needed to detect and repair a broken adapter.

These are operational and personal decision metrics, not claims about hiring outcomes.

## 9. Glossary

- **Source listing:** one offer as represented by one job board.
- **Snapshot:** normalized listing content valid from an observed point in time.
- **Observation:** evidence that a source listing was checked, whether changed or unchanged.
- **Vacancy cluster:** one probable real-world vacancy represented by one or more source listings.
- **Preset:** versioned eligibility, ranking, and notification configuration.
- **Eligibility:** hard pass/fail decision.
- **Ranking:** score among eligible jobs.
- **Source lifecycle:** active/stale/removed state derived from source observations.
- **User workflow:** private job-search state such as saved or applied.
- **Material change:** configured field change significant enough to trigger re-ranking or an alert.
