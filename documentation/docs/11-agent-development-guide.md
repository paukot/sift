# Agent development guide

## 1. Purpose

This file tells human and AI contributors how to modify the application without violating product invariants. It is not a substitute for reading the relevant domain document.

## 2. Read-before-change map

| Work area | Required documents |
|---|---|
| Any source adapter | `02-source-feasibility-and-compliance.md`, `04-system-architecture.md`, source policy record |
| Database model | `05-data-model.md` and affected ADRs |
| Matching/dedup | `06-matching-ranking-and-deduplication.md`, `12-acceptance-criteria.md` |
| Gemini/Discord | `07-ai-and-notifications.md`, `09-security-operations-and-deployment.md` |
| Analytics | `08-market-analytics.md`, source-health requirements |
| Deployment/ops | `09-security-operations-and-deployment.md` |
| Scope/priority | `01-product-vision-and-scope.md`, `10-delivery-roadmap.md` |

If implementation and documentation disagree, stop and surface the conflict. Do not silently reinterpret an invariant.

## 3. Architecture rules

- Keep controllers, queue jobs, console commands, and React pages thin.
- Put business behavior in named application/domain services with typed inputs and outputs.
- Use readonly DTOs/value objects across module boundaries, not untyped arrays.
- Do not put cross-module business behavior in model events/observers, service providers, or global helpers.
- Do not import another module’s infrastructure layer. Use its public application contract.
- Do not create a microservice without a new accepted ADR.
- Do not add an external search engine, message broker, or second database without measurements and an ADR.
- Redis is never the sole owner of durable state.
- Use exact decimal/integer value objects for money, not floating point.
- Store all timestamps in UTC and inject a clock into time-sensitive domain logic.

## 4. Source adapter rules

An adapter change must include:

- effective source-policy reference;
- declared capabilities;
- allowed host/path validation;
- conservative rate/concurrency behavior;
- fixture examples with sensitive/prohibited content removed;
- parser version change when behavior changes;
- classified failures;
- health metric impact;
- a clear stop on login, challenge, CAPTCHA, or forbidden route;
- no stealth, proxy rotation, user-token use, or access-control bypass.

Never copy a browser-observed internal `/api/` endpoint into an adapter if the source policy or robots directives prohibit it.

Selectors and source-specific parsing stay inside the source adapter directory. Canonical normalization belongs in the shared normalization/taxonomy modules.

## 5. Deterministic domain rules

Matching, ranking, lifecycle, deduplication, and analytics must expose versions. Do not use:

- current time without an injected evaluation timestamp;
- random values without a seeded, recorded purpose;
- collection/database row order as a tie-breaker;
- Gemini output;
- Redis-only state;
- locale-dependent implicit parsing.

A behavior change increments the relevant version and states whether historical recalculation is required.

## 6. Database-change checklist

- Identify ownership: shared, tenant, or user.
- Add explicit foreign keys and uniqueness constraints.
- Preserve source and version provenance.
- Consider existing rows and a reversible rollout.
- Avoid unbounded table scans in queued hot paths.
- Add indexes based on documented queries.
- State retention and deletion effects.
- State whether derived projections/facts must rebuild.
- Never remove source history as a shortcut for changing a projection.

## 7. Queue-job checklist

- Stable idempotency key.
- Unique database constraint where possible.
- Explicit timeout, attempts, and backoff.
- Retryable/permanent failure classification.
- Post-commit dispatch when reading newly written rows.
- Correlation/source/run context in structured logs.
- No secrets or large raw bodies in the queue payload.
- Safe behavior after duplicate delivery and worker restart.
- Correct queue so AI/browser work cannot starve ingestion/notifications.

## 8. AI change checklist

- Source policy permits third-party AI processing.
- Inputs are minimized and personal data is removed.
- Listing text is clearly untrusted data.
- No tools or network access are granted to the model.
- Output schema and prompt are versioned.
- Strict validation and evidence checks exist.
- Budget, rate-limit, timeout, and cache behavior are explicit.
- Core behavior is unchanged when the provider is disabled.
- Deletion invalidates derived output.

Keep prompts in versioned files rather than inline strings spread across classes.

## 9. Frontend rules

- Keep domain computations on the server; the client displays explanations and collects configuration.
- Type Inertia page props and shared contracts.
- Use accessible labels, keyboard interactions, focus states, and semantic HTML.
- Preserve query/filter state in the URL where practical.
- Use cursor pagination for feeds.
- Display salary context and data uncertainty, never only a bare number.
- Show source and AI provenance.
- Require confirmation for merge/split, purge, source suspension, and secret rotation.
- Do not render raw source HTML.

## 10. Task format for agents

Use tasks with bounded outcomes:

```markdown
## Outcome
Implement immutable role preset activation and preview.

## In scope
- Matching/Application and Matching/Infrastructure
- preset migrations and Inertia pages

## Out of scope
- ranking formula changes
- notifications
- source adapters

## Contracts
- active versions are immutable
- preview does not activate or notify
- exact input identity follows docs/06

## Acceptance examples
...

## Validation
...
```

One task should not combine a new adapter, schema redesign, UI redesign, and deployment change.

## 11. Implementation sequence for a feature

1. Read the relevant docs and inspect existing code paths.
2. State assumptions and identify the public module contract.
3. Update or add contract/DTO/value object.
4. Make the smallest schema change if needed.
5. Implement domain/application behavior.
6. Wire infrastructure and presentation.
7. Validate success, retry, duplicate, and failure paths.
8. Run formatting/static analysis/targeted tests/build checks defined by the repository.
9. Update docs/ADR when behavior or decisions changed.
10. Report files changed, validation evidence, and remaining risk.

## 12. Validation philosophy

Even though exact tooling is selected at bootstrap, implementation should maintain:

- unit checks for pure normalization, matching, lifecycle, and scoring rules;
- fixture-based adapter parser checks;
- database integration checks for idempotency and unique constraints;
- contract checks for Laravel–Playwright JSON Schema;
- notification outbox duplicate/retry checks;
- policy-gate checks proving forbidden requests never execute;
- analytics reconciliation checks;
- a small end-to-end smoke flow using fake external services.

Do not use live job boards as the default test suite.

## 13. Prohibited shortcuts

- Scraping a disallowed path because it is technically reachable, exception for when it turns out to be not possible to be done without scraping.
- Treating a failed poll as removal evidence.
- Overwriting a snapshot instead of adding history.
- Copying private user state onto a shared cluster/listing.
- Using an LLM response as authoritative structured data without validation.
- Sending one notification per source copy of a vacancy.
- Logging payloads to debug secrets or personal data.
- Adding broad service classes called `Helper`, `Manager`, or `Utils` without a focused domain role.
- Introducing a package instead of understanding an existing framework capability.
- Unrequested refactors outside the task boundary.

## 14. Definition of done

A task is done when:

- its stated acceptance examples pass;
- product and architecture invariants remain true;
- errors are visible and classified;
- retries are safe where relevant;
- security and source policy are enfo
