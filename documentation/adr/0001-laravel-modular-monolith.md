# ADR-0001: Laravel modular monolith

- Status: Accepted
- Date: 2026-12-11

## Context

The product needs web UI, scheduled polling, queues, PostgreSQL, Redis, source adapters, personal workflow, analytics, Gemini enrichment, Discord notifications, and an optional browser worker. The owner has Laravel experience and is open to Python for architectural learning.

The expected initial team and load do not justify distributed services. Python’s strongest advantage would be advanced analytical/ML work, which is outside the MVP.

## Decision

Build the core as a Laravel 13 modular monolith with Inertia React TypeScript, PostgreSQL, Redis, Scheduler, queues, and Horizon.

Run Playwright TypeScript as one isolated worker because browser dependencies and resource/security controls differ from the web application. Communicate through a versioned JSON Schema queue contract.

Use Python only later for a bounded service when a measured analytical requirement and a specific Python capability justify it.

## Consequences

### Positive

- Uses the owner’s strongest framework.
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

## Alternatives considered

- Django + Celery: capable but adds owner learning without solving the main risks.
- FastAPI microservices: too much contract/deployment work for the MVP.
- Laravel with Livewire: valid simpler UI alternative, but Inertia React was selected for typed complex filter/chart state.
- Playwright inside the PHP container: rejected due to resource and security isolation needs.

## Revisit when

- analytical computation cannot be expressed maintainably in SQL/PHP;
- independent scaling is supported by measurements;
- team ownership splits by service;
- deployment/release coupling creates repeated incidents;
- the owner decides to replace React with Livewire before substantial UI implementation, documented by a superseding ADR.

Reference: [Laravel 13 support policy](https://laravel.com/docs/13.x/releases). External facts were rephrased for licensing compliance.
