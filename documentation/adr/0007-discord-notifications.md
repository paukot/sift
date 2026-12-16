# ADR-0007: Transactional Discord Notifications, Channel Verification, and Delivery Controls

- Status: Accepted
- Date: 2026-12-16

## Context

Phases 1 to 4 established policy-gated ingestion, exact and fuzzy vacancy clustering (`job_clusters`), deterministic preset matching, and the personal workflow. Phase 5 adds owner notifications over Discord without weakening Sift's determinism, security, privacy, or source-isolation invariants:

1. **Cluster-level identity:** Notifications must represent one deduplicated vacancy cluster with every active source link rather than emitting duplicate alerts per board copy.
2. **Durability without ingestion coupling:** Transient Discord outages or `429` rate limits must never roll back listing ingestion or match evaluation commits, and losing Redis must not lose pending or failed alert records.
3. **Consent and secret hygiene:** Discord DMs require explicit verification; bot tokens and webhook URLs must stay encrypted at rest and redacted from exceptions, delivery attempts, logs, and Inertia props; private owner workflow notes must never enter outbound messages.
4. **Outbound HTTP isolation:** `Tests\Unit\Architecture\HttpAccessTest` enforces that outbound HTTP stays strictly audited rather than scattered across application code.

## Decision

### 1. Transactional PostgreSQL outbox keyed by cluster and preset version

- Four PostgreSQL tables store notification state: `notification_channels`, `notification_rules`, `notification_outbox`, and `notification_delivery_attempts`.
- `EvaluateSnapshots` and `ProjectFeed::forCluster` call `MatchNotificationEnqueuer` (`EnqueueMatchNotifications`) inside the same PostgreSQL transaction as `match_evaluations` and `cluster_feed_items`.
- Every outbox row carries a unique deterministic `idempotency_key` (`u:{user}:ch:{channel}:cl:{cluster}:pv:{presetVersion}:{eventType}:{eventVersion}`), inserted via `insertOrIgnore` (`insertIfAbsent`). Re-ingesting unchanged listings, merging copies into an existing cluster, or re-projecting the feed preserves the exact `cluster_id` and `idempotency_key` and never creates a second alert.
- Queued delivery runs via `DeliverNotificationJob` on the dedicated `notifications` Horizon queue (`afterCommit()`), carrying only the `outboxId` UUID — never secrets or listing descriptions.

### 2. Discord DM verification, explicit webhook fallback, and isolated outbound HTTP

- Webhook URLs (`https://discord.com/api/webhooks/{id}/{token}` on allowed Discord hosts) are encrypted at rest with Laravel `Crypt::encryptString` inside `EloquentNotificationChannelRepository` and decrypted only at send time inside `DiscordWebhookTransport`.
- Discord Bot DM channels validate the recipient's numeric snowflake ID, hash a short-lived 6-character challenge code with SHA-256 (`verification_expires_at` +15 minutes), and mark `verified_at` only after owner confirmation.
- `DiscordBotDmTransport` opens and caches the DM channel ID via `/users/@me/channels`, classifies Discord JSON error `50007` (recipient DMs blocked) and `10013`/`50001`/`401`/`403`/`404` as `PERMANENT_FAILURE`, and surfaces sanitized diagnostics on both the channel and the `/notifications` page.
- Permanent DM failures never silently reroute. An item routes to a `:fb:{fallbackChannelId}` outbox entry only when the channel explicitly references an enabled, verified webhook channel owned by the same user.
- All Discord HTTP traffic is consolidated into a single audited `DiscordHttpClient` (HTTPS + Discord host allowlist + `withoutRedirecting()` + `SecretRedactor`), allowlisted in `HttpAccessTest`, while local development and tests default `sift.fakes.discord=true` (`FakeChannelDeliveryTransport`) with `NotificationGateway` preserving `NotificationGatewayContractTest`.

### 3. Deterministic rendering, quiet hours, rate limits, digests, and source-health separation

- `DiscordMessageRenderer` formats deterministic messages under Discord's 2,000-character limit (`1900`-char ceiling), escaping Markdown formatting and neutralizing `@everyone`, `@here`, `<@`, `<#`, `<&` mentions in untrusted source text, always ordering deterministic match reasons before any optional AI summary and omitting all private workflow notes.
- `EnqueueMatchNotifications` enforces `QuietHoursWindow` (`DEFERRED_QUIET_HOURS` in the configured IANA timezone such as `Europe/Warsaw`), hourly/daily immediate delivery caps, and `material_change_cooldown_minutes` (`SUPPRESSED_COOLDOWN`). Scheduled commands `notifications:dispatch` (every minute) and `notifications:digest` (hourly for `hourly_batch` and `daily_digest` rules) drive deferred retries, bounded `RetryBackoff` (`MAX_ATTEMPTS = 5`, honoring `Retry-After` capped at `3600s`), and digests.
- `RecordSourceRunOutcome` emits separate `source_health` triggers (`EnqueueSourceHealthNotifications`) when a source circuit breaker opens or reopens; rule validation enforces separate job-alert and source-health rules.

## Consequences

### Positive

- Multi-board vacancies produce a single notification containing every live board link and deterministic match rationale.
- Transient Discord failures recover cleanly via `not_before` + `RetryBackoff` without duplicating accepted deliveries, and permanent `50007` DM errors are immediately visible and recoverable via explicit fallback or UI retry.
- Secrets (`SIFT_DISCORD_BOT_TOKEN`, webhook URLs) and private owner notes never appear in logs, outbox rows, delivery attempts, or Inertia props.

### Negative

- Immediate-mode notifications under hourly/daily caps defer via `not_before` and rely on the `notifications:dispatch` scheduler running every minute.
- Linking a Discord Bot DM requires creating a Discord application with a `SIFT_DISCORD_BOT_TOKEN` sharing at least one server with the owner, whereas private server webhooks require zero bot configuration.

## Alternatives considered

- **Laravel built-in Notifications / Mail-style channels:** Rejected; Sift requires a durable PostgreSQL transactional outbox with explicit idempotency keys, attempt history, quiet-hours deferral, and visible permanent-failure fallback diagnostics tied to `cluster_id`.
- **Silent automatic fallback from failed DMs to any webhook:** Rejected; silently moving private DMs into a channel webhook violates explicit user consent and privacy rules (`docs/07`, section 10).

## Revisit when

- Follow-up reminder alerts, newly disclosed salary triggers, or Discord OAuth2 interactive linking are prioritized beyond the MVP (`docs/07`, section 6).
