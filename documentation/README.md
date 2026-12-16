# Polish IT Job Radar

Documentation and implementation plan for a self-hosted application that collects Polish IT job offers, normalizes and deduplicates them, matches them against configurable role presets, tracks the application workflow, sends Discord alerts, and analyzes the Polish IT job market over time.

## Recommendation in one page

Build a **modular Laravel monolith** with:

- Laravel 13 on a supported PHP 8.3–8.5 runtime.
- PostgreSQL as the system of record and initial search/analytics engine.
- Redis for queues, cache, locks, and rate limiting.
- Laravel Scheduler, queues, and Horizon for polling and asynchronous work.
- Inertia + React + TypeScript for the web interface.
- A small, isolated Playwright + TypeScript worker only for sources that both permit automation and require browser rendering.
- Gemini as optional, asynchronous enrichment. Deterministic rules remain authoritative.
- A Discord bot for direct messages. Channel webhooks may be offered as the simpler fallback.
- Docker Compose for local development and the first self-hosted deployment.

Laravel is the lower-risk choice because the intended developer already knows it. Django is also capable, but Python does not materially improve this workload until advanced data science becomes a central requirement. The difficult work is source access, normalization, history, deduplication, and reliable background processing rather than framework syntax.

## Product boundary

The first release is a **single-user application** that is structurally ready for multiple users. It does not auto-apply for jobs, bypass site controls, or use Gemini to decide whether a role is relevant.

Automated collection for a source remains disabled until its current terms, robots directives, and permitted acquisition method have been reviewed. No Fluff Jobs and Just Join IT currently disallow their `/api/` paths in `robots.txt`; Bulldogjob disallows `/feeds`; the:protocol and Pracuj publish content signals that permit search/reference use and reject AI training. These signals are useful evidence, not a substitute for terms review or legal advice.

## Documentation map

1. [Product vision, scope, and requirements](01-product-vision-and-scope.md)
2. [Source feasibility and compliance](02-source-feasibility-and-compliance.md)
3. [Technology stack decision](03-technology-stack.md)
4. [System architecture](04-system-architecture.md)
5. [Canonical data model](05-data-model.md)
6. [Matching, ranking, and deduplication](06-matching-ranking-and-deduplication.md)
7. [AI summaries and Discord notifications](07-ai-and-notifications.md)
8. [Market analytics](08-market-analytics.md)
9. [Security, operations, and deployment](09-security-operations-and-deployment.md)
10. [Delivery roadmap](10-delivery-roadmap.md)
11. [Agent development guide](11-agent-development-guide.md)
12. [Acceptance criteria](12-acceptance-criteria.md)
13. [Architecture decisions](docs/adr/README.md)

## Decisions that must remain stable

- A source listing and a deduplicated vacancy are different entities.
- Source lifecycle and personal application status are different state machines.
- Matching and ranking are deterministic, versioned, and explainable.
- Gemini summarizes; it does not match, rank, or deduplicate.
- PostgreSQL contains durable state. Redis is disposable.
- Every source is an independent adapter with its own policy, schedule, limits, and kill switch.
- Playwright is a last resort, not the default HTTP client.
- Salary context is never discarded. B2B net + VAT and employment gross amounts are not presented as directly equivalent.
- Failed source runs never count as evidence that every missing offer was removed.

## Assumptions

- Initial use is personal and low volume.
- Listings may be in Polish or English.
- The initial sources are No Fluff Jobs, Just Join IT, the:protocol, Bulldogjob, and Pracuj.pl.
- The desired presets initially include PHP/Laravel and Playwright/TypeScript roles, but the model supports any IT specialty.
- “Near live” means source-specific polling, usually every 5–30 minutes where permitted. It does not mean streaming.
- The app links back to the original source and stores only content allowed by the source policy.

## Suggested first implementation milestone

Do not begin with all five adapters. Complete Phase 0 and then prove the architecture with:

1. one permitted, structurally simple source;
2. the canonical listing/snapshot model;
3. one PHP/Laravel preset;
4. deterministic matching and a basic feed;
5. a source-health screen.

Only then add Discord, Gemini, broader analytics, and additional adapters. This order tests the highest-risk assumption first: whether stable, permitted source acquisition is possible.

## Research date

Source and framework research was performed on **2026-12-11**. Re-check all external policies and version numbers before implementation.

Content derived from external sources was rephrased for compliance with licensing restrictions.
