# ADR-0002: Deterministic core with optional AI

- Status: Accepted
- Date: 2026-12-11

## Context

The application needs explainable job relevance, repeatable market facts, and reliable alerts. Generative models can summarize unstructured listings but may vary, fail quota limits, or produce unsupported statements.

## Decision

Eligibility, ranking, normalization, lifecycle, deduplication, and analytical measures use deterministic, versioned rules. They do not consume Gemini output.

Gemini is an optional asynchronous enrichment provider used for structured summaries and prose over precomputed facts. Output must pass a versioned JSON Schema and evidence validation. Every source separately controls whether its content may be sent to a third party.

The application remains functional when all AI features are disabled.

## Consequences

### Positive

- Every match is explainable and reproducible.
- Provider outage or price change does not disable the product.
- Cost is bounded to a small set of valuable listings.
- Model changes do not silently alter job filtering or historical analytics.
- Source-specific AI permissions can be enforced.

### Negative

- Deterministic taxonomy and matching rules require maintenance.
- Summaries may duplicate some normalized extraction work.
- Natural-language nuance is not used directly in scoring in the MVP.

## Alternatives considered

- LLM-only relevance scoring: rejected as non-deterministic, expensive, and hard to audit.
- Embeddings for all matching/deduplication: deferred until a measured recall problem exists.
- No AI: viable, but optional summaries can reduce review time when evidence and policy controls exist.

## Revisit when

A controlled experiment demonstrates that a non-deterministic technique improves a specific metric enough to justify cost and audit requirements. Any AI-assisted score must remain a separate visible signal and cannot silently replace hard eligibility rules.

Reference: [Gemini structured output](https://ai.google.dev/gemini-api/docs/structured-output). External facts were rephrased for licensing compliance.
