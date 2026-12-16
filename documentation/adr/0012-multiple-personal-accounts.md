# ADR-0012: Multiple personal accounts

- Status: Accepted
- Date: 2026-12-16

## Context

Sift was built for one owner: one user, one tenant, and a single `operate-sources` gate that compared the signed-in email with `OWNER_EMAIL`. The owner wants to give a friend their own account: own presets, feed, workflow, applications, blocked companies, notifications and AI setting, reading the same collected market data, without being able to touch the sources, the installation's settings or the owner's private data.

## Decision

1. **Two roles, stored on the user.** `users.role` is `owner` or `member` (database check). The migration gives the account matching `OWNER_EMAIL` the owner role; afterwards that variable is only input to `OwnerSeeder`. `role` is not mass assignable.
2. **A tenant per person.** Each account gets its own `personal` tenant, so ownership columns separate people without new ones.
3. **Shared and private data.** Shared, readable by every account: sources, listings, snapshots, job clusters, employers, taxonomy, market analytics. Private, owned by one user: presets and their versions, feed items, job states, notes, tags, external applications, blocked companies, notification channels, rules and outbox, AI setting and timezone, the personal funnel, feed visit times.
4. **Two gates.** `use-sift` allows any account that is not deactivated. `operate-sources` allows the owner only.

   | Area | Owner | Member |
   |---|---|---|
   | Dashboard | with source health and counts | "My search" only |
   | Feed, vacancy page, workflow, applications, presets | yes | yes, own rows |
   | Notifications | yes, incl. source-health events | yes, without source-health events |
   | Summaries, analytics, blocked companies, account | yes | yes, own rows |
   | Sources, quarantine, listing inspection, Horizon | yes | 403 |
   | Duplicate review, merge and split | yes | 403 |
   | Global settings (collection window, AI key and budgets), People | yes | 403 |

   Another account's record answers 404, as if it did not exist.
5. **No public signup.** The owner creates, resets and deactivates members on **Settings → People** or with `php artisan users:create <email> --member`. The password is generated, shown once, and changed by the member on **Account**; there is no email infrastructure and no reset link.
6. **Deactivation is a soft delete.** It ends the sessions, disables the person's channels and stops matching, alerts and summaries for them. Their rows stay.
7. **Background work covers everyone.** Matching, feed projection, notifications, summaries and the personal funnel run for every active account with active presets.

## Consequences

### Positive

- A second person can search without seeing or changing anything of the first.
- `CrossUserIsolationTest` lists every route under what protects it, so a new route fails the suite until that is decided.

### Negative

- The owner can read any account's data through the database; this is not isolation from the operator.
- Collection is shared: each board has one request budget and one set of search terms, set by the owner. If search terms are later taken from presets (FEAT-904, not merged at the time of writing), they must combine the active presets of all accounts, and a member's searches will then change what is collected.
- A deactivated member cannot be reactivated from the page; that takes a database change.
- AI budgets are one pool for all accounts.

## Alternatives considered

- One shared tenant with a user column: rejected, because tenant-scoped tables (presets, job states) would still need a per-user filter everywhere.
- A separate installation for the friend: rejected, because it would collect every board twice.
- Invitation links or self-registration: rejected, because nothing needs signup on a tailnet of two.

## Revisit when

More than a few people use one installation, or it is reachable outside a tailnet: then per-account budgets, a second factor and the source review of ADR-0003 are due.
