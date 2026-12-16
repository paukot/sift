# ADR-0001: Laravel modular monolith

- Status: Accepted
- Date: 2026-12-11

## Context

The product needs web UI, scheduled polling, queues, PostgreSQL, Redis, source adapters, personal workflow, analytics, Gemini enrichment, Discord notifications, and an optional browser worker. The admin has Laravel experience and is open to Python for architectural learning.

The expected initial team and load do not justify distributed services. Python’s strongest advantage would be advanced analytical/ML work, which is outside the MVP.

## Decision

Build the core as a Laravel 13 modular monolith with Inertia React TypeScript, PostgreSQL, Redis, Scheduler, queues, and Horizon.

Run Playwright TypeScript as one isolated worker because browser dependencies and resource/security controls differ from the web application. Communicate through a versioned JSON Schema queue contract.

Use Python only later for a bounded service when a measured analytical requirement and a specific Python capability justify it.

## Consequences

### Positive

- Uses the developer’s strongest framework.
- One source of truth and transactional boundary.
- Simple deployment and debugging.
- First-party scheduler/queue operations.
- Modules give agents and future contributors clear boundaries without distributed-system cost.
- Playwright remains independently constrained and scalable.

### Negative

- PHP is less convenient for notebook/data-science workflows.
- Module boundaries require discipline because the framework does not enforce them automatically.
- A React/TypeScript UI adds a second language even before Playwright.
- One deployment can couple release cadence across modules.

## Installed versions (Phase 1)

Recorded at the end of Phase 1 from `composer show --direct`, `package-lock.json` (installed `node_modules`) and the lerd services. Composer constraints in `composer.json` and `package.json` stay the source of truth for allowed ranges; this list records what the Phase 1 platform was validated against.

| Component | Version |
| --- | --- |
| PHP | 8.5.13 |
| Laravel framework | 13.46.0 |
| Inertia Laravel adapter | 3.8.0 |
| Laravel Horizon | 5.52.0 |
| Laravel Pint | 1.32.3 |
| Larastan | 3.16.0 |
| Deptrac | 4.7.3 |
| PHPUnit | 12.5.48 |
| PostgreSQL | 16.15 |
| Redis server | 7.4.11 |
| phpredis extension | 6.3.0 |
| Node.js | 26 (`.node-version`; 26.14.0 used for validation) |
| React and React DOM | 19.3.1 |
| Inertia React adapter (`@inertiajs/react`) | 3.11.0 |
| Vite | 8.4.2 |
| TypeScript | 7.0.2 |
| Tailwind CSS | 4.3.5 |
| ECharts | 6.1.0 |

## Alternatives considered

- Django + Celery: capable but adds developer learning without solving the main risks.
- FastAPI microservices: too much contract/deployment work for the MVP.
- Laravel with Livewire: valid simpler UI alternative, but Inertia React was selected for typed complex filter/chart state.
- Playwright inside the PHP container: rejected due to resource and security isolation needs.

## Revisit when

- analytical computation cannot be expressed maintainably in SQL/PHP;
- independent scaling is supported by measurements;
- team ownership splits by service;
- deployment/release coupling creates repeated incidents;
- the admin decides to replace React with Livewire before substantial UI implementation, documented by a superseding ADR.

Reference: [Laravel 13 support policy](https://laravel.com/docs/13.x/releases). External facts were rephrased for licensing compliance.
