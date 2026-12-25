# Architecture decision records

Architecture decision records (ADRs) preserve decisions that implementation agents must not silently change.

## Status values

- `Proposed`
- `Accepted`
- `Superseded by ADR-NNNN`
- `Rejected`

## Index

- [ADR-0001: Laravel modular monolith](0001-laravel-modular-monolith.md)
- [ADR-0002: Deterministic core with optional AI](0002-deterministic-core-optional-ai.md)
- [ADR-0003: Policy-gated source adapters](0003-policy-gated-source-adapters.md)
- [ADR-0004: Canonical ingestion pipeline](0004-ingestion-pipeline.md)
- [ADR-0005: Deterministic matching, exact-identity clusters, the personal feed and the private workflow](0005-matching-pipeline.md)
- [ADR-0006: Cross-source deduplication, workflow reconciliation and source expansion](0006-deduplication-and-source-expansion.md)
- [ADR-0007: Transactional Discord notifications, channel verification, and delivery controls](0007-discord-notifications.md)
- [ADR-0008: Optional Gemini summaries behind a per-source permission](0008-gemini-summaries.md)
- [ADR-0009: Daily analytics facts computed from snapshot history](0009-market-analytics.md)
- [ADR-0010: Retention, revocation, recovery and release safety](0010-hardening-and-release.md)
- [ADR-0011: Admin-controlled collection](0011-admin-controlled-collection.md) (supersedes the restrictive parts of ADR-0003)
- [ADR-0012: Multiple personal accounts](0012-multiple-personal-accounts.md)
- [ADR-0013: One company across its legal forms](0013-companies-across-legal-forms.md)
- [ADR-0014: Copies of ads the user applied to outlive retention](0014-kept-ads.md)
- [ADR-0015: One daily Discord reminder about the user's own search](0015-daily-search-reminder.md)

## Template

```markdown
# ADR-NNNN: Decision title

- Status: Proposed
- Date: YYYY-MM-DD

## Context
## Decision
## Consequences
## Alternatives considered
## Revisit when
```

Changing an accepted decision requires a new ADR that supersedes it. Do not edit history to make an old decision appear different.
