# Security, operations, and deployment

## 1. Threat model

The application processes untrusted internet content, stores job-search history, holds Discord and Gemini credentials, and may run a browser. Main threats are:

- malicious HTML or prompt injection in listings;
- server-side request forgery through arbitrary URLs;
- leaked bot/API credentials;
- unauthorized access to personal notes and applications;
- source blocks caused by excessive requests;
- parser changes causing silent corruption or mass removals;
- browser sandbox escape or resource exhaustion;
- duplicate alerts and queue storms;
- prohibited retention or AI submission;
- misleading analytics during source outages.

## 2. Security controls

### Input and rendering

- Treat every source field as untrusted.
- Convert descriptions to safe plain text or sanitize with an allowlist before rendering.
- Escape React output and never use raw HTML without a reviewed sanitizer.
- Validate URLs against the effective source host allowlist.
- Block private, loopback, link-local, file, and non-HTTP(S) destinations.
- Limit response size, redirects, content types, and decompression ratio.
- Use parameterized queries and validated DTOs.

### Browser worker

- Separate container and low-privilege user.
- Domain allowlist and restricted outbound networking.
- Fresh browser context per task.
- No arbitrary scripts, user selectors, downloads, extensions, or persistent profiles.
- CPU, memory, execution-time, and artifact limits.
- Keep Chromium sandboxing enabled according to Playwright’s [container guidance](https://playwright.dev/docs/docker); do not copy an unsafe root configuration into production without review.
- Patch browser images frequently.

### Authentication and authorization

- Local development may use a seeded admin.
- Any network-accessible deployment requires authentication.
- Use secure, HTTP-only, same-site cookies, CSRF protection, password hashing, and session rotation.
- Scope private rows by tenant/user from the start.
- Before multi-user release, add policy tests that prove cross-user isolation.
- Do not expose a public API until it has a separate authorization and rate-limit design.

Deployment defaults to set before the application is reachable beyond the local machine:

- Set `APP_ENV=production` (it turns on the secure session cookie, and the admin seeder then requires `ADMIN_PASSWORD` instead of the development fallback `password`).
- Behind a reverse proxy, configure trusted proxies so `Request::ip()` is the client address. Otherwise every visitor shares the proxy address and the login throttle (`email|ip`, five attempts a minute) lets anyone lock the admin out.
- Keep `.env.example` values (`APP_ENV=local`, the development password) out of any deployed environment.

### Secrets

- Secrets come from a deployment secret store or protected environment injection.
- Never commit `.env`, tokens, webhook URLs, or browser cookies.
- Encrypt application-stored channel credentials with a rotatable key.
- Redact headers, URLs containing secrets, prompts, and notification payloads from logs.
- Rotate Discord/Gemini credentials after suspected exposure and audit their use.

## 3. Compliance enforcement

Policy enforcement occurs in three places. Since [ADR-0011](../adr/0011-admin-controlled-collection.md) the board policies grant every permission and allow every page of their hosts except login, account and apply pages; the checks below still run, and the rate, concurrency and collection window they enforce are the admin's settings.

1. **Before acquisition:** host, forbidden paths, method, rate, concurrency, collection window, kill switch and circuit breaker (review expiry too, though no board policy expires before 2099).
2. **Before storage:** raw body, description, personal-data stripping, and retention.
3. **Before use:** UI display, export, notification content, and third-party AI submission.

A source kill switch must prevent new jobs from beginning and cause queued jobs to exit safely. Revocation can trigger a policy-specific purge workflow.

## 4. Observability

### Structured logs

Include:

- correlation/trace ID;
- source, policy, and adapter version;
- ingestion run and queue job IDs;
- listing external ID or safe hash;
- queue, attempt, duration, and outcome;
- failure category and reason code.

Exclude source description text, personal notes, API keys, bot tokens, webhook URLs, and unredacted AI prompts.

### Metrics

- last successful and attempted run by source;
- discovered/fetched/created/changed/unchanged/quarantined counts;
- parse completeness and required-field failure rate;
- request/rate-limit/access-block counts;
- queue depth, age, runtime, retries, and dead letters;
- Playwright use, duration, and challenge rate;
- snapshots and deduplication rate;
- match volume and notification latency;
- Gemini calls, schema failures, tokens, latency, and estimated cost;
- Discord success/rate-limit/permanent failure rate;
- retention and backup outcomes.

### Alerts

- source stale beyond its service objective;
- CAPTCHA/403 (policy review expiry no longer applies to the boards, ADR-0011);
- parser failure above threshold;
- queue oldest-job age above target;
- sudden listing count drop without healthy source evidence;
- AI budget threshold;
- notification permanent failures;
- backup or restore verification failure;
- disk/database growth threshold.

## 5. Source circuit breaker

Open the circuit when a configurable rolling threshold sees:

- access blocks or challenges;
- systemic parse failure;
- invalid/empty discovery response;
- rate-limit violations;
- policy expiration.

While open, no automatic retry storm occurs. The operations page shows the cause, last safe request, and manual recovery steps. A half-open probe must still obey source policy.

## 6. Retention defaults

Source-specific rules override these examples:

| Data | Default |
|---|---:|
| Raw response body | 7 days (Settings, "Days to keep fetched pages", 0-90) |
| Parsed source payload | 90 days, only when permitted |
| Normalized snapshots | 24 months |
| Lightweight observations | 24 months, then aggregate |
| Daily aggregate facts | indefinite if non-reconstructive and permitted |
| Application logs | 30–90 days |
| AI request text | do not persist separately |
| Valid AI output | while the corresponding snapshot is retained |
| Notification payload | 90 days |
| Delivery metadata | 12 months |
| Personal workflow | until user deletion |
| Backups | 30–90 days |

Deletion must cover object storage, database text, search vectors, summaries, notification copies, caches, exports, and eventual backup expiry.

## 7. Backup and recovery

- Encrypted daily PostgreSQL backup off the application host.
- Point-in-time recovery if hosting supports it.
- Object artifacts backed up only when policy allows and only within retention.
- Document Redis as disposable; no recovery dependency.
- Quarterly restore test into an isolated environment.
- Record restore duration, integrity checks, and failures.

Initial targets:

- RPO: 24 hours for personal MVP; reduce to 1 hour if application workflow becomes critical.
- RTO: 4 hours for personal MVP.

## 8. Deployment topology

```text
reverse-proxy
  └─ laravel-web
laravel-scheduler
laravel-worker-poll-fetch
laravel-worker-match-notify
laravel-worker-ai-analytics
playwright-worker
postgresql
redis
optional: error tracker / metrics collector
```

A single VPS is acceptable initially. Give Playwright its own memory limit and the ability to move to another host. Production should use immutable images, explicit migrations, health checks, graceful worker shutdown, and rollback to the prior image.

## 9. Deployment procedure

1. Build and scan immutable images.
2. Run formatting, static analysis, automated checks, and contract validation.
3. Back up the database before risky migrations.
4. Deploy code compatible with both old and new schema where needed.
5. Run migrations explicitly.
6. Restart scheduler/workers gracefully.
7. Verify database, Redis, queue, source-policy, and UI health.
8. Execute a fixture-based ingestion smoke test, not an uncontrolled live crawl.
9. Verify test notification and optional AI call in staging.
10. Monitor error/queue/source metrics and keep a rollback path.

## 10. Environments

### Local

Docker Compose, fixture sources, fake Discord/Gemini adapters by default. Live source calls require an explicit opt-in and approved policy.

### Staging

Production-like containers and sanitized fixtures. Use permitted, very low-rate source probes only where necessary. Separate Discord channel/bot and Gemini project.

### Production

Real secrets, backups, monitoring, HTTPS, authentication, source policies, retention jobs, and least-privilege credentials.

## 11. Operational runbooks

Create runbooks during implementation for:

- source blocked or terms changed;
- parser regression;
- false mass removal;
- queue backlog;
- duplicate notification incident;
- leaked secret;
- Gemini quota/cost spike;
- PostgreSQL restore;
- source-content deletion request;
- deduplication rollback;
- failed migration/rollback.

## 12. Service objectives

For enabled, healthy, HTTP-acquired sources:

- 95% of scheduled polls start within 2 minutes of schedule.
- 95% of new observed listings are normalized within 5 minutes.
- 95% of qualifying immediate alerts are attempted within 1 minute after match commit.
- No duplicate alert for the same idempotency key.
- Source-health view updates within one run interval.

These objectives exclude source-side publication delay, blocked collection, quiet hours, and digest scheduling.

## 13. Single-laptop Tailscale deployment

To run Sift in Docker on a second laptop, deployed with `./deploy.sh`, follow [DEPLOYMENT.md](../../DEPLOYMENT.md). This section covers serving a lerd installation on the machine that runs it.

Sift runs natively as a private application on one laptop, exposed only to the admin's tailnet over HTTPS. It has the admin's account and any member accounts the admin created ([ADR-0012](../adr/0012-multiple-personal-accounts.md)); nobody can sign up.

### Prerequisites and environment values

Before starting services outside `local` development:

- Set `APP_ENV=production` so secure cookies become default and `AdminSeeder` rejects empty or development passwords.
- Set `ADMIN_PASSWORD` to a strong secret and `APP_URL=https://<machine>.<tailnet>.ts.net`.
- Keep `TRUSTED_PROXIES=127.0.0.1,::1` (loopback proxies only; never `*`) so `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Port`, and `X-Forwarded-Proto` from local reverse proxies resolve `Request::ip()`, HTTPS scheme detection, and `throttle:login` (`5` attempts per `email|ip` per minute) accurately without allowing arbitrary client spoofing.
- Keep `SESSION_LIFETIME=10080` (7 days), `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, and HTTP-only cookies enabled.

### Running workers, scheduler, and Tailscale Serve

- **Workers & scheduler (lerd or CLI):** Run the queue supervisor (`php artisan horizon`, managed in lerd as the `horizon` worker) and the scheduler (`php artisan schedule:work`, managed in lerd as the `schedule` worker) so `sources:schedule`, `ingestion:dispatch-pending-fetches`, `ingestion:finalize-stuck-runs`, and `ingestion:prune-raw` run automatically.
- **Tailnet-only HTTPS (`tailscale serve`):** follow [runbook 12](../runbooks.md#12-reach-sift-over-tailscale-and-let-a-friend-in). lerd's web server answers only the site's own names, so pointing `tailscale serve` straight at port 80 returns 404. **Never enable Tailscale Funnel** or public port forwarding.

### Operating sources and laptop-sleep behavior

- **Backup & restore:** Snapshot PostgreSQL before schema or data changes (`pg_dump` / `lerd` `db` `snapshot` and `restore`); never commit `.env` or dumps to the repository.
- **Enabling a real board:** After deployment, publish policy changes idempotently (`php artisan sources:publish-policy --all`), sync taxonomy (`php artisan taxonomy:sync`), and run a dry-run probe (`php artisan sources:probe <code>`) before flipping a board on in `/operations/sources`. All real boards seed `enabled=false` and `APPROVED` (ADR-0011); a database seeded earlier keeps its `RESTRICTED` versions until `sources:publish-policy --all` publishes the new ones.
- **Collection window and laptop sleep:** Boards run strictly inside the collection window set in **Settings → Job search** (default `Mon-Fri 08:00-18:00 Europe/Warsaw`; a board may have its own, and "any time" removes it). Changing it publishes a new policy version of each board, shown as `vN` on Sources health. Outside that window, probes, command-line runs, queued fetches, and scheduled polls refuse cleanly with zero outbound requests. The one exception is the admin's **Run now** button: that run and its detail fetches may contact the board at any hour, at most once every 10 minutes per source, with every other policy check and the rate limit still applied. When the laptop sleeps through scheduled intervals or working hours, missed windows are not back-filled; polling resumes normally in the next open window, and listing `stale`/`removed` progression only advances on complete, unobstructed runs.

External technical guidance was rephrased for compliance with licensing restrictions.
