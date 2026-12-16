# Source policy drafts

One YAML file per job board. Each file records the policy the application publishes for that board at the default settings, as described in `documentation/docs/02-source-feasibility-and-compliance.md` (section 5) and [ADR-0011](../adr/0011-owner-controlled-collection.md). Key names follow the `source_policies` fields in `documentation/docs/05-data-model.md` (section 4).

Since ADR-0011 Sift is treated as the owner's personal tool: every board is `APPROVED`, every page of its hosts is allowed except login, account and apply pages, and every permission is granted. The owner sets the rate, the collection window and how long fetched pages are kept in **Settings → Job search**; each change there is published as a new policy version, so these files show the defaults, not necessarily what a running system has.

## Reading a record

| Key | Meaning |
|---|---|
| `status` | Lifecycle state, see below. |
| `acquisition_method` | The channel the adapter uses (`public_list_pages`, `sitemap_then_public_page`). |
| `permissions` | What may be done with the data. All granted since ADR-0011. |
| `allowed_hosts` | Hosts the HTTP gate may contact, including redirect targets. |
| `allowed_paths` | Paths per host; `/*` allows every page of the host. |
| `forbidden_paths` | Robots-style prefixes the gate always refuses, even when allowed: login, registration, account and apply pages only. A leading `*` matches anywhere in the path, for apply pages under each job's address. |
| `robots_signals` | Content signals recorded from `robots.txt` at review (for example `use=reference`). Evidence only; they gate nothing. |
| `rate` | `requests_per_minute` (Settings, 1-30, default 6) and `max_concurrency` (Settings, 1-5, default 1). |
| `polling_window` | When the source may be contacted: `timezone` (IANA), `days` (ISO-8601 weekdays, 1 is Monday), `start` inclusive and `end` exclusive as `HH:MM` local time, no overnight windows. Set in Settings as the collection window for all boards, or a board's own window; the default is Monday to Friday 08:00-18:00 Europe/Warsaw. "Any time" removes it, as for the fake source. Outside it the gate sends no unattended request and the scheduler skips the source; "Run now" still works. |
| `retention` | `raw_body_days` (Settings, "Days to keep fetched pages", 0-90, default 7; 0 keeps none) and `normalized_history_days`. |
| `attribution` | Link-back requirements. |
| `robots_reviewed_at`, `terms_reviewed_at`, `next_review_at`, `reviewer` | Review history. Reviews no longer gate collection, so `next_review_at` is 2099-12-31. |
| `notes` | What the adapter reads, and the owner's decision. |

## Status meanings

- `UNREVIEWED`: no requests may be made.
- `REVIEWING`: fixture and manual research only. No requests.
- `APPROVED`: requests constrained by the effective policy. Every board since ADR-0011.
- `RESTRICTED`: only the specified discovery or metadata operations. Used by the board policies before ADR-0011; older versions keep it.
- `SUSPENDED`: automatic circuit breaker or policy concern. No requests.
- `REVOKED`: no further collection. The retention and deletion workflow begins.

## Rules

- A record becomes an immutable, effective-dated `source_policies` version only through the Sources module (seeded or created by an owner action). Editing these files does not change a running system.
- The values the application uses live in `App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog`, and a test keeps them equal to these files. Change both together. The seeder never replaces an existing policy outside the local and testing environments, so after changing the catalog run `php artisan sources:publish-policy --all` (or give one source code). It publishes a new version only for a source whose policy differs, prints what changed and never touches the kill switch, so a second run reports nothing to publish.
- A change in Settings to a board's rate, its collection window or the days fetched pages are kept publishes a new policy version of that board (of every board for the shared window and retention). Sources health shows the version as `vN` next to the status.
- The kill switch, the circuit breaker and the challenge detector are not policy settings: a challenge, CAPTCHA, login wall or HTTP 403 stops the source whatever the policy says. Sift never solves CAPTCHAs, uses stealth or rotates proxies.
- All five boards stay `enabled: false` by default until the owner enables them in Operations. `phase0-review.md` is the original Phase 0 review, kept as history.
