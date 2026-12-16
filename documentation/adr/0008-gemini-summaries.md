# ADR-0008: Optional Gemini summaries behind a per-source permission

- Status: Accepted
- Date: 2026-12-16

## Context

Phase 6 adds the optional AI enrichment of ADR-0002: structured summaries of long listings. Listing text is untrusted and partly personal, sending it to a processor is a separate disclosure from storing it (docs/02, section 7), calls cost money, and nothing in the core may come to depend on them.

At the time of this decision **no real source policy permits it**: all five boards have `store_description: false` and `third_party_ai: false`. This phase builds the pipeline and changes no policy.

## Decision

### 1. Two permissions plus the owner's switch

A listing is sent only when all of these hold: the owner switched AI on (off by default); the open source policy is `APPROVED` or `RESTRICTED`, its review has not lapsed, and it sets both `store_description` and `third_party_ai`; a description is stored; and the listing is not removed. `GateSummary` is the only place that decides, and it runs when work is requested and again just before the call. The source's kill switch stops collection, not processing of already stored text; use `SUSPENDED` or `third_party_ai: false` to stop AI use.

### 2. Minimized, labeled input

`BuildSummaryInput` sends metadata the policy allows plus the description as labeled lines (`paragraph:4`, `skills.required:2`), at most 8,000 characters. Contact lines are dropped, and email addresses, links, handles and phone numbers are removed. Nothing about the user is included. The request declares no tools, and listing text travels only as user content.

### 3. One schema for decoding and validation

The prompt and schema are files under `app/Modules/Summaries/Resources/`, versioned by `SummaryContract`. The schema constrains Gemini's decoding and is applied again by `SummaryOutputValidator`, which also requires every factual claim to cite a line that was actually sent. A failing answer is discarded whole. There is no repair and no automatic retry, so a model that keeps failing cannot keep spending; the owner can ask again.

### 4. Durable work, cache and budget in PostgreSQL

- `ai_summary_jobs` is unique on `(snapshot_id, cache_key)`, where the key covers provider, model, prompt version, schema version, policy version and input hash. An identical input under the same release is copied, not paid for again.
- `ai_usage_days` books one request and its estimated tokens and cost under a row lock before each call, then settles to the reported figures. Purging summaries does not give budget back.
- `summaries:dispatch` (every five minutes) picks up vacancies that are in the feed and not dismissed or archived, so cost is bounded to listings the owner would look at. It also retries due work and deletes output a source no longer permits.

### 5. Deletion

A replaced snapshot's summary is invalidated at once. `PurgeListingText` raises `ListingTextPurged`, which deletes everything derived from that source. A revoked permission hides summaries immediately and the next sweep deletes them.

### 6. Without Gemini, the description is the summary

With no Gemini key, the vacancy page shows the first 60 words of the stored description, followed by `...` when it was cut. It is computed when the page is viewed, never stored and never sent, so the AI switch does not apply. The policy must set `display_description_locally`, which no real board does today. The fake provider is therefore on by default only in tests; locally it is opted into with `SIFT_FAKE_GEMINI=true`. The fake source permits description storage, local display and AI, so both paths can be tried locally.

### 7. Isolation

`GeminiHttpClient` is the third audited outbound HTTP client (`HttpAccessTest`): HTTPS to `generativelanguage.googleapis.com` only, no redirects, key in a header. Failure messages carry the status code alone, because API error text can quote the request. AI work runs on the `ai` queue.

## Consequences

### Positive

- Matching, ranking, deduplication, feed and alerts do not read AI output (`Phase6ExitGateTest`).
- Every shown claim can be checked against the line it cites.

### Negative

- With today's policies the feature sends nothing from any real board.
- A person's name written in running prose is not detected by the redactor.
- Evidence shows that a line was cited, not that the line supports the claim.
- Token prices default to 0, so the cost limit is inactive until they are configured; request and token limits still apply.

## Alternatives considered

- **Summarize from metadata only:** rejected; it restates the fields the page already shows.
- **A provider SDK:** rejected; one REST call does not justify a dependency.
- **Summarize every ingested listing:** rejected; most are never looked at.
- **AI summary inside Discord alerts:** deferred. It would copy derived source text into the outbox, which purging would then also have to cover.

## Revisit when

A source grants permission for AI processing, fixture comparisons justify another model or prompt, or summaries are wanted in notifications.
