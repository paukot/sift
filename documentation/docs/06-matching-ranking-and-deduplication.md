# Matching, ranking, and deduplication

## 1. Principles

- Eligibility and ranking are separate stages.
- The same versioned inputs always produce the same result.
- Every result explains itself with stable reason codes and evidence.
- Unknown data is handled explicitly, never treated as a silent match.
- Gemini has no role in matching, ranking, or duplicate identity.
- Cross-source deduplication is conservative because a false merge can hide a real opportunity.

## 2. Preset model

A preset version contains:

- role families and title phrases;
- required, preferred, neutral, and excluded technologies;
- allowed seniorities;
- allowed locations/countries and work modes;
- maximum office days/frequency;
- allowed contracts;
- whether salary is considered at all (`considerSalary`, default true);
- salary floor by compatible salary context;
- salary period conversion (`salaryConversion`: `none` by default, or `period`);
- required languages;
- employer allow/block lists;
- agency policy;
- maximum listing age;
- source allowlist;
- unknown-value policies;
- component weights;
- eligibility and notification thresholds.

The configuration document is schema 2. Unknown-value policies cover salary, seniority, work mode, contract, location and `officeFrequency`: the office days of a hybrid listing that does not state them. A stored schema 1 document is read as schema 2 with `officeFrequency: penalize`, `considerSalary: true` and `salaryConversion: none`; before schema 2, unknown office days reused the work mode policy, which rejected most hybrid listings, because boards rarely state office days.

With `considerSalary: false` no salary rule can fail or penalise a listing (`SALARY_NOT_CONSIDERED`, a note), the salary weight is shared by the other components, and completeness ignores salary. The floors and the conversion setting are kept for when salary is considered again.

### Example PHP/Laravel preset

```json
{
  "name": "PHP / Laravel Poland Remote",
  "roles": ["backend", "fullstack"],
  "titleIncludeAny": ["PHP", "Laravel", "Backend Developer", "Software Engineer"],
  "titleExcludeAny": ["WordPress", "Magento", "Drupal"],
  "skills": {
    "requiredAny": ["php", "laravel"],
    "preferred": ["php-8", "postgresql", "redis", "docker", "rest", "testing"],
    "excludedRequiredSkills": ["wordpress"]
  },
  "seniority": ["mid", "senior"],
  "workModes": ["remote", "hybrid"],
  "maxOfficeDaysPerWeek": 1,
  "contracts": ["b2b", "employment"],
  "unknownPolicies": {
    "salary": "penalize",
    "seniority": "allow",
    "workMode": "reject",
    "contract": "reject"
  },
  "weights": {
    "role": 25,
    "skills": 25,
    "seniority": 10,
    "salary": 15,
    "location": 10,
    "contract": 5,
    "freshness": 5,
    "completeness": 5
  },
  "eligibilityThreshold": 50,
  "notificationThreshold": 75
}
```

### Example Playwright/TypeScript preset

Use `playwright` and `typescript` as required/preferred technology terms rather than raw substrings. Include role families such as QA automation, SDET, test automation, and frontend/full-stack only when desired. Exclude roles where “playwright” refers only to a bonus if the user requires daily use.

## 3. Text and taxonomy matching

Normalization steps:

1. Unicode normalization and locale-aware case folding.
2. HTML removal and safe plain-text extraction.
3. Phrase/token matching with word boundaries.
4. Alias resolution through a versioned dictionary.
5. Context validation for ambiguous aliases.
6. Requirement level preservation: required, optional, mentioned, excluded.

Avoid unconstrained substring rules. `go` must not match “Django,” and `TS` must not become TypeScript without a technology context.

Negation and requirement level matter. “Laravel is not required” cannot be normalized as a required Laravel skill. Source-structured skill sections take precedence over free-text inference.

## 4. Eligibility

Hard rules run before scoring. A listing is ineligible when any required condition fails:

- excluded title phrase;
- explicit excluded technology in a configured disqualifying context;
- no overlap with required role/technology set;
- unacceptable seniority, location, work mode, office frequency, or contract;
- known salary below a hard floor in a comparable context;
- missing salary when the preset says `REJECT`;
- missing or inadequate required language;
- blocked employer or agency policy;
- listing older than the configured limit;
- source outside the allowlist.

Each unknown material field has one policy:

- `ALLOW`: eligible, no penalty unless the component specifies one.
- `PENALIZE`: eligible, component receives a configured reduced score.
- `REJECT`: ineligible.

Stable reason-code examples:

- `TITLE_ROLE_MATCH`
- `TITLE_EXCLUDED_PHRASE`
- `REQUIRED_SKILL_MATCH`
- `REQUIRED_SKILL_MISSING`
- `EXCLUDED_SKILL_REQUIRED`
- `SALARY_COMPARABLE_ABOVE_MINIMUM`
- `SALARY_BELOW_MINIMUM`
- `SALARY_UNKNOWN_ALLOWED`
- `SALARY_INCOMPARABLE`
- `REMOTE_MODE_MATCH`
- `OFFICE_FREQUENCY_TOO_HIGH`
- `SENIORITY_MISMATCH`

## 5. Ranking

Eligible listings receive an integer score from 0 to 100.

| Component | Default maximum |
|---|---:|
| Role/title fit | 25 |
| Technology fit | 25 |
| Seniority fit | 10 |
| Salary fit | 15 |
| Work mode/location fit | 10 |
| Contract fit | 5 |
| Freshness | 5 |
| Data completeness | 5 |
| Total | 100 |

Weights are configurable but normalize to 100.

### Role/title

- Exact canonical role and desired title phrase: full component.
- Role or title alone, when both are configured: 80% or 60%.
- Configured related role: partial fixed score (not implemented yet).
- Generic “software engineer” without domain evidence: lower score.

### Technology

Reference formula:

When the listing marks at least one skill as required (ranking-2):

```text
stack_fit  = listing's required skills covered by any preset skill (required, preferred or neutral)
             ÷ listing's required skills
skill_fit  = required_coverage × 0.60 + preferred_coverage × 0.20 + stack_fit × 0.20
skill_points = skill_fit × configured_skill_weight
```

Parts the preset does not configure (no preferred skills, say) drop out and the rest is renormalised. `STACK_FIT` carries `{covered, uncovered}` and is a match from 70% up, otherwise a note. A listing with no required-level skill (a board that publishes no levels) keeps the ranking-1 formula:

```text
skill_fit = required_coverage × 0.70 + preferred_coverage × 0.30
```

Coverage uses canonical terms and explicit requirement levels. A preset term counted as required is satisfied by a required or mentioned listing term, not by an optional one (`REQUIRED_SKILL_OPTIONAL_ONLY` notes that case).

### Salary

- Compare only matching contract/currency/period/tax contexts unless an explicit conversion model is enabled.
- The only conversion model is period conversion (`period-1`, opt in with `salaryConversion: period`): hourly, daily and yearly amounts and floors are compared as monthly, at 168 hours, 21 working days or 1/12 of a year per month, in integer minor units rounded half up. Currency, tax basis and contract are never converted; an unknown period is not convertible. The evidence of a converted comparison states the factor and both monthly amounts.
- Below hard floor means ineligible.
- At the floor receives a baseline.
- Fixed bands above the floor increase score to the component cap.
- Unknown/incomparable values follow the preset policy.
- Never compare B2B net + VAT directly with UoP gross by default.

### Freshness

Use fixed bands and the supplied evaluation timestamp:

- 0–2 days: 100%.
- 3–7 days: 75%.
- 8–14 days: 50%.
- 15–30 days: 25%.
- older: 0%.

Use source publication time when trustworthy; otherwise first-seen time and label it accordingly.

### Completeness

Reward known preset-relevant fields. Completeness cannot compensate for poor role fit.

### Stable ordering

1. score descending;
2. source publication timestamp descending;
3. first-seen timestamp descending;
4. cluster ID ascending.

## 6. Evaluation identity and reprocessing

The deterministic input identity includes:

- listing snapshot ID and content hash;
- preset version and hash;
- dictionary version;
- matcher and ranking versions;
- evaluation timestamp used for freshness;
- the conversion version: `none`, or `period-1` for a preset that converts salary periods while considering salary.

A matching input hash prevents duplicate evaluations. Activating a preset version, or changing its settings, schedules recalculation without mutating history. Activating a dictionary does not: a new dictionary reaches a listing when it is next observed or fetched and normalised again. A deploy that bumps the matcher, ranking or conversion version recalculates nothing by itself; `php artisan presets:recalculate` queues every active preset version once, then `feed:rebuild` refreshes the feed after the `match` queue drains.

## 7. Source identity and snapshots

Exact source duplicates resolve by:

1. `(source, external_id)`, or
2. `(source, canonical_url)` if no external ID exists.

A changed content hash creates a new snapshot under the same source listing. It is not a new vacancy.

## 8. Cross-source deduplication

### Candidate generation

Avoid all-pairs comparison. Generate candidates with blocking keys:

- normalized employer + normalized title;
- employer + role + location;
- employer + technology signature + publication window;
- permitted description fingerprint;
- canonical employer domain + salary band.

### Similarity evidence

| Signal | Weight |
|---|---:|
| Employer identity | 30 |
| Title/role similarity | 25 |
| Description fingerprint | 20 |
| Location/work-mode compatibility | 10 |
| Salary/contract overlap | 10 |
| Publication proximity | 5 |

Decisions (`similarity-2`):

- **Strong identity → automatic**, whatever the score, when all of these hold: both listings point to the same employer record, the normalized titles are identical, neither employer is agency-like, location/work mode does not contradict, salary does not contradict, and the stated seniority levels do not differ. Unknown location or salary evidence does not contradict.
- 90–100: automatic cluster, only when mandatory employer compatibility passes.
- 75–89: review candidate; remain separate until confirmed.
- below 75: separate.

When either description fingerprint is unknown, the 20 fingerprint points cannot be earned, so the review bar is taken as a share of the reachable 80 points (`score × 100 ≥ 75 × 80`, so 60 or more). The automatic score threshold is not scaled.

An automatic merge never brings together two listings marked different, including through a third listing that resembles both.

Missing evidence is unknown, not agreement. Agency listings require extra care because the named employer may be the recruiter rather than the hiring company.

### Fingerprints

- exact hash after safe normalization catches copied descriptions;
- token shingles/MinHash can identify near-copy text later;
- fingerprints are used only if policy permits processing the underlying text;
- do not make embeddings an MVP dependency.

### Cluster representative

Choose deterministically:

1. active over inactive;
2. direct employer over agency, when known;
3. more complete canonical data;
4. newer material snapshot;
5. configured source priority;
6. stable source-listing ID.

All source links remain visible. The cluster remains active while any member is active.

### Manual controls

- merge clusters;
- split a listing from a cluster;
- mark pair as permanently same/different;
- record reason, user, time, and prior automatic evidence;
- recalculate the feed and analytics after changes.

## 9. Material changes

Material by default:

- salary range or context;
- work mode or office frequency;
- contract types;
- role/seniority;
- required technologies/languages;
- employer identity;
- source closure/removal/reactivation.

Non-material by default:

- punctuation or whitespace;
- reordered benefits;
- tracking parameters in the URL;
- insignificant description formatting.

A material change triggers re-evaluation. It creates a second notification only if configured and the new event version has not been delivered.

## 10. Worked example

A listing states “Senior PHP Developer,” Laravel and PostgreSQL required, Redis optional, remote in Poland, B2B 22–27k PLN net + VAT/month, published yesterday.

For the example PHP preset:

- role: 25/25;
- skills: PHP + Laravel required and PostgreSQL/Redis preferred, for example 23/25;
- seniority: 10/10 if senior is allowed;
- salary: evaluated only against a B2B net + VAT floor;
- location: 10/10 for remote Poland;
- contract: 5/5;
- freshness: 5/5;
- completeness: based on relevant known fields.

The evidence stores exact canonical terms and source fields. Gemini wording cannot alter the result.

## 11. Preset UX safeguards

- Preview impact before activation.
- Show why a sample was included or excluded.
- Warn when requirements produce zero historical matches.
- Reject negative weights or totals that cannot normalize.
- Require currency/period/tax/contract context for salary floors.
- Show estimated alert volume from recent data.
- Keep old versions and permit rollback by reactivation, never mutation.
