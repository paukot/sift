# ADR-0010: Retention, revocation, recovery and release safety

- Status: Accepted
- Date: 2026-12-16

## Context

Phase 8 has to make the system safe to keep running: content must expire or be withdrawn, a lost database must come back, and a crash or an outage must not send anything twice.

## Decision

1. **Expiry redacts, it does not delete rows.** Past retention, superseded snapshots lose their description, source attributes and technology evidence; titles and structured facts stay so history, analytics and the user's workflow remain readable. A source's own retention applies when it is shorter than the global 730 days. The current snapshot of a live listing is kept.
2. **Revocation is a policy status.** `sources:revoke` publishes a `REVOKED` policy with no permissions, then deletes the source's content and retires its listings with reason `source_revoked`, which analytics does not count as market removal. Neither the seeder nor `sources:publish-policy` replaces a revoked policy.
3. **Notification rows outlive their content.** The idempotency key is what prevents a second alert, so payloads are emptied and the row stays.
4. **An interrupted send is never repeated automatically.** A delivery left in `SENDING` may have arrived, so it becomes a visible failure the owner can retry.
5. **A field the policy refuses is dropped where listings are stored and where messages are built,** not only by each adapter not reading it.
6. **Backups are encrypted `pg_dump` archives** (libsodium secretstream, key outside the database), kept 30 days. A backup counts only once it has been restored: `backup:verify` restores into a new database and never writes to an existing one.
7. **Security headers are set by the application,** so they hold behind any proxy. The content policy is off in the local environment, where development tooling injects inline scripts.

## Consequences

- A restored backup can bring back content that was purged or revoked after it was made; the restore runbook repeats those steps.
- Losing `SIFT_BACKUP_KEY` makes the backups unreadable.
- Backups sit on the same machine unless `SIFT_BACKUP_PATH` points elsewhere.

## Alternatives considered

- Deleting expired snapshots: breaks history, facts and the workflow that points at them.
- Retrying interrupted sends: trades a possibly missing alert for a possibly duplicated one; the documented guarantee is at most once.
- A backup package: a new dependency for what `pg_dump` and libsodium already do.

## Revisit when

The system gets a second user, is reachable beyond a private network, or enables a source that permits storing descriptions.
