# Technology stack decision

## 1. Decision

Use **Laravel 13 as a modular monolith**. Use Python later only for a bounded analytical service if measured needs justify it.

The developer’s Laravel experience is decisive. Both Laravel and Django can support this system, while Laravel reduces framework learning and operational uncertainty. The project’s hard problems are source contracts, parsing, normalization, idempotency, history, and policy enforcement. Rewriting those problems in an unfamiliar framework does not improve the outcome.

[Laravel 13](https://laravel.com/docs/13.x/releases) was released on 2026-03-17, supports PHP 8.3–8.5, and receives security fixes through 2028-03-17. Reconfirm the supported release when implementation starts.

## 2. Laravel versus Django

| Criterion | Laravel | Django | Decision |
|---|---|---|---|
| Developer productivity | Existing experience | Learning cost | Laravel |
| Scheduled polling | First-party scheduler | Usually cron/Celery Beat | Laravel |
| Queues and operations | First-party queues + Horizon | Celery is mature but adds configuration | Laravel |
| Admin UI | Build app UI; optional admin package | Excellent built-in admin | Slight Django advantage |
| PostgreSQL | Strong | Strong | Tie |
| Heavy data science | PHP/SQL adequate for current scope | Python ecosystem is stronger | Django only if this becomes central |
| Browser automation | Separate Playwright worker either way | Separate Playwright worker either way | Tie |
| Gemini integration | HTTP or Laravel AI SDK | Google SDKs are often Python-first | No meaningful product advantage |
| Deployment familiarity | Higher | Lower | Laravel |
| Agent readability | Good with explicit DTOs/modules | Good with typing/modules | Tie if conventions are enforced |

### When to reconsider Django or FastAPI

Reconsider a Python service only when at least one applies:

- statistical/ML workloads dominate development;
- pandas/Polars pipelines cannot be expressed cleanly in SQL;
- independent scaling of analytical computation is measured as necessary;
- a team with stronger Python ownership joins;
- a specific Python library creates a clear, tested advantage.

Do not split languages merely to “learn architecture.” The isolated Playwright worker already provides a useful multi-runtime boundary without dividing the core domain.

## 3. Chosen stack

### Backend

- Laravel 13.
- PHP 8.4 or 8.5, pinned in the container and CI.
- Composer with a committed lock file.
- Laravel HTTP client for permitted source requests.
- Laravel Scheduler for dispatching poll jobs.
- Redis-backed Laravel queues.
- Laravel Horizon for queue visibility and worker balancing.
- Eloquent for transactional CRUD; query builder or explicit SQL for analytical queries.

### Frontend

- Inertia.js with React and TypeScript.
- Laravel’s official React starter approach rather than a separate SPA API.
- Tailwind CSS.
- A small accessible component layer, selected and pinned during bootstrap.
- Apache ECharts or another evaluated chart library for analytics.

Why Inertia + React:

- one deployable application and one authentication/session model;
- TypeScript for dense filter and chart state;
- no speculative public API;
- clear page props/actions for agents to trace;
- React ecosystem for tables and visualizations.

A Livewire implementation is a valid lower-complexity alternative. Select it instead if the admin strongly prefers an all-PHP UI. Do not use both for equivalent product screens.

### Data

- PostgreSQL as the durable system of record.
- Relational columns for identity and frequently filtered facts.
- `jsonb` for variable source attributes, evidence, and versioned configurations.
- PostgreSQL full-text search initially. Its current documentation covers built-in [full-text search](https://www.postgresql.org/docs/current/functions-textsearch.html), [JSON/JSONB](https://www.postgresql.org/docs/current/datatype-json.html), and materialized views.
- Daily fact tables for dashboards. Use materialized views only where refresh behavior fits.
- No Elasticsearch/OpenSearch in the MVP. Add a search service only after query measurements show PostgreSQL is insufficient.

### Ephemeral infrastructure

- Redis for queues, locks, rate limits, and cache.
- Redis must not be the only copy of a source cursor, workflow state, outbox event, or notification result.

### Browser worker

- Node.js LTS, version pinned at bootstrap.
- Playwright with TypeScript.
- Separate container, queue, resource limits, and domain allowlist.
- JSON Schema contract shared with Laravel.
- Browser traces/screenshots only for failures and only when source policy allows retention.

Playwright supports browser-context isolation and provides an official Linux container approach; consult the [Playwright Docker guidance](https://playwright.dev/docs/docker) and [CI guidance](https://playwright.dev/docs/ci). Browser execution remains a fallback because it costs more and breaks more often than ordinary HTTP retrieval.

### AI

- Gemini Developer API behind an application-owned `SummaryProvider` interface.
- Structured JSON outputs validated against a versioned schema. Google documents [JSON Schema structured output](https://ai.google.dev/gemini-api/docs/structured-output).
- A model name in configuration, never hard-coded into domain logic.
- Free-tier availability is a convenience, not a system guarantee. Official [pricing](https://ai.google.dev/gemini-api/docs/pricing) and [rate limits](https://ai.google.dev/gemini-api/docs/rate-limits) can change and must be checked at deployment.
- Optional Laravel AI SDK use is acceptable if it preserves provider isolation and structured validation.

### Notifications

- Discord bot for DMs.
- Channel webhook as a simpler fallback if DMs prove unreliable.
- Laravel notification channel implemented as an adapter around Discord’s REST API.
- Outbox table plus queued delivery.

Discord describes webhooks as a way to post to channels rather than a general DM mechanism in its [webhook documentation](https://docs.discord.com/developers/resources/webhook). A bot application is therefore required for direct messages. Users can disable DMs, so delivery must expose a permanent-failure state and offer a channel fallback.

### Development and deployment

- Docker Compose for local development and first production deployment.
- Containers/processes: reverse proxy, web/PHP, scheduler, queue workers, Playwright, PostgreSQL, Redis.
- Object storage or a mounted volume for short-lived raw payloads/failure artifacts, only when policy permits.
- GitHub Actions or the repository’s selected CI system for lint, static analysis, tests, and image builds.
- Sentry-compatible error tracking and OpenTelemetry-compatible traces where useful.

## 4. Recommended dependencies by capability

Select exact packages during project bootstrap and record them in an ADR. Prefer framework or standard-library capabilities first.

| Capability | Preferred approach |
|---|---|
| DTOs/validation | PHP readonly DTOs plus Laravel validation; add a data package only if it materially reduces mapping code |
| Static analysis | PHPStan/Larastan at a strict but achievable level |
| Formatting | Laravel Pint |
| Architecture checks | Deptrac or equivalent import-boundary tests |
| Queue dashboard | Laravel Horizon |
| Application debug | Telescope in local/staging only, with sensitive-data filtering |
| API contracts | JSON Schema for Laravel–Playwright and AI output |
| Charts | ECharts, evaluated for accessibility and bundle size |
| Currency precision | PostgreSQL `numeric`; PHP value object using integer minor units or decimal strings |
| HTML sanitization | Maintained allowlist-based sanitizer; never render raw source HTML |

Do not add a repository abstraction for every Eloquent model. Use repositories only at real module or infrastructure boundaries.

## 5. Version policy

- Pin runtime major/minor versions in Docker.
- Commit lock files.
- Depend on supported stable releases, not preview versions.
- Run dependency updates on a schedule.
- Record the original versions in an ADR and let automated dependency tooling propose patches.
- Review framework support windows quarterly.
- Never let generated agent changes silently upgrade a major framework or database version.

## 6. Cost profile

The MVP can run on one VPS, but browser automation and observability increase memory needs.

Low-cost baseline:

- one web process;
- one scheduler;
- queue workers separated by queue priority;
- managed or local PostgreSQL;
- Redis;
- Playwright worker stopped or limited when unused;
- Gemini free tier where available, protected by daily budget;
- Discord bot API.

Do not assume the five boards can be polled every minute. Source policy, request cost, and usefulness favor 5–30 minute source-specific intervals with incremental discovery.

## 7. Rejected designs

### Microservices for every source

Rejected for the MVP. They add deployment, contracts, retries, tracing, and data-consistency work without team or scale justification.

### Python-only to gain “AI readiness”

Rejected. Gemini is an HTTP service, and market facts are primarily relational/SQL. Python is not required for either.

### Playwright for every board

Rejected. It increases CPU/memory use, maintenance burden, and access-control risk. Use it only after ordinary permitted retrieval fails.

### AI-first matching

Rejected. It is expensive, non-deterministic, difficult to audit, and unnecessary for explicit user preferences.

### Elasticsearch from day one

Rejected. PostgreSQL search and indexed filters are sufficient until measured otherwise.

## 8. Sources

- [Laravel 13 release and support policy](https://laravel.com/docs/13.x/releases)
- [Django 6.0 release notes](https://docs.djangoproject.com/en/6.0/releases/6.0/)
- [Celery Django integration](https://docs.celeryq.dev/en/latest/django/)
- [PostgreSQL JSON types](https://www.postgresql.org/docs/current/datatype-json.html)
- [PostgreSQL full-text search](https://www.postgresql.org/docs/current/functions-textsearch.html)
- [Playwright Docker](https://playwright.dev/docs/docker)
- [Gemini structured output](https://ai.google.dev/gemini-api/docs/structured-output)
- [Gemini rate limits](https://ai.google.dev/gemini-api/docs/rate-limits)
- [Discord webhooks](https://docs.discord.com/developers/resources/webhook)

External content was rephrased for compliance with licensing restrictions.
