# Market analytics

## 1. Purpose

The analytics area should answer practical questions about the Polish IT job market and the user’s own search without overstating the dataset. It measures listings observed from enabled sources, not the entire labor market.

Every dashboard must disclose:

- date range and timezone;
- active filters;
- raw listing or deduplicated vacancy count basis;
- included sources and source-health gaps;
- sample size;
- salary compatibility/conversion rules;
- last refresh and aggregation version.

## 2. Core dashboards

### Market overview

- active deduplicated vacancies;
- new, removed, and reactivated vacancies by day/week;
- source listing count and deduplication ratio;
- percentage with disclosed salary;
- remote/hybrid/office distribution;
- contract and seniority distribution;
- source freshness and outage timeline.

### Role and skill demand

- vacancies by role family and seniority;
- most frequent required and optional technologies;
- technology trend over 7/30/90-day windows;
- technology co-occurrence, such as Laravel + PostgreSQL + Redis;
- share of roles requiring a technology, not only raw counts;
- rising/declining terms with minimum sample thresholds.

### Salary

- median, quartiles, min/max, and sample size;
- grouped by role, seniority, contract, currency, period, tax basis, location, and work mode;
- salary-disclosure rate by source and role;
- distribution rather than only averages;
- original-context view by default;
- optional exchange-rate conversion clearly labeled.

Do not combine B2B net + VAT/month with employment gross/month in one distribution unless the user explicitly chooses a documented conversion model. Currency conversion alone does not make tax bases equivalent.

### Location and work arrangement

- vacancies by city/region;
- remote/hybrid/office trends;
- stated office-frequency distribution;
- remote roles restricted to Poland versus cross-border remote when detectable;
- location “unknown” as a visible category.

### Source coverage

- listings and clusters per source;
- overlap matrix showing the same vacancy on multiple boards;
- unique contribution by source;
- freshness, parse completeness, and salary-disclosure differences;
- source outages marked on time-series charts.

### Personal funnel

For each preset:

- observed source listings;
- deduplicated vacancies;
- eligible;
- above alert threshold;
- seen/saved/shortlisted;
- applied/interviewing/offers;
- dismissed and top reason codes;
- median time from first seen to user action.

This is a personal workflow report, not a statistically valid hiring probability model.

## 3. Time semantics

Use distinct dates correctly:

- `source_published_at`: claimed by the source;
- `first_seen_at`: first observed locally;
- `observed_at`: check time;
- `valid_from`/`valid_to`: local snapshot validity;
- `removed_at`: explicit or inferred disappearance.

When source publication is unavailable or unreliable, trend charts use first-seen time and label it. The app cannot know the exact source change time between observations.

## 4. Count bases

Default to deduplicated vacancy clusters. Offer a switch:

- **Vacancies:** clusters, suitable for market demand.
- **Source listings:** board postings, suitable for coverage and source behavior.

A cluster counts as active while at least one member source listing is active. Cluster history must handle merge and split changes using the aggregation version and, where necessary, recalculation.

## 5. Daily fact generation

After source runs settle, an analytics queue builds daily facts from snapshots and lifecycle events.

Recommended facts:

- `daily_market_facts` by date/source/role/seniority/location/work mode/contract/count basis;
- `daily_technology_facts` by date/technology and optional role/seniority;
- `daily_salary_facts` by compatible salary context;
- `daily_source_health` by source;
- `daily_preset_funnel` by user/preset version.

Keep aggregate logic versioned. A repair command can rebuild a date range from source history. Facts must reconcile to a sampled raw query.

## 6. Trend definitions

### Share of demand

```text
technology_share = active deduplicated vacancies containing term
                   / active deduplicated vacancies in selected role universe
```

### Change

Show absolute and percentage change, but suppress or warn for small baselines. A rise from 1 to 3 jobs is +200% but only two additional vacancies.

### Smoothed trend

Use a documented 7-day rolling average for noisy daily counts. Always make the raw count available.

### Listing duration

Estimate duration from first seen to explicit/inferred removal. Right-censor still-active listings rather than treating today as a confirmed close date.

### Source overlap

```text
overlap(A, B) = clusters with active members from A and B
```

Also report Jaccard similarity or each source’s unique share only after sample sizes are shown.

## 7. Data-quality indicators

For every selected slice, calculate:

- salary-known rate;
- known seniority/work-mode/contract/location rates;
- normalization warning count;
- quarantined record count;
- deduplication confidence distribution;
- affected-source outage hours;
- AI-summary coverage separately, never as data quality for authoritative fields.

A market drop that coincides with source outage should be annotated and excluded from automated “decline” narratives unless enough unaffected sources confirm it.

## 8. AI-generated market narratives

Optional Gemini narratives receive only precomputed facts and caveats, not raw listings. A narrative request includes:

- date range and filter labels;
- counts, rates, sample sizes, and change calculations;
- source-health incidents;
- explicit instructions not to infer causality.

The UI presents the measured table beside the generated text. The narrative must use wording such as “in the observed dataset,” not “the Polish market” without qualification.

## 9. Exports

MVP exports:

- filtered personal job feed as CSV/JSON;
- preset configuration as JSON;
- chart data as CSV;
- source-health report.

Exports must respect source policies and omit full descriptions or raw content unless explicitly allowed. Private notes appear only in a personal workflow export.

## 10. Future analysis

After enough clean history exists:

- employer hiring trends;
- skill adjacency recommendations;
- role-specific salary models with transparent assumptions;
- application conversion by preset and source;
- change frequency and listing longevity;
- geographical commute analysis;
- anonymized cross-user benchmarks with explicit consent.

Do not implement forecasts until there is enough representative history and a documented validation method.
