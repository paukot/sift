# Source policy drafts

One YAML file per job board. Each file is a dated draft of the policy described in `documentation/docs/02-source-feasibility-and-compliance.md` (section 5). Key names follow the `source_policies` fields in `documentation/docs/05-data-model.md` (section 4).

## Reading a record

| Key | Meaning |
|---|---|
| `status` | Lifecycle state, see below. |
| `acquisition_method` | The channel a future adapter would use (`sitemap_discovery`, `manual_url_capture`). |
| `permissions` | What may be done with the data. `false` is denied, `pending_review` is undecided and treated as denied. |
| `allowed_hosts` | Hosts the HTTP gate may contact, including redirect targets. |
| `allowed_paths` | Candidate paths per host. They have no effect unless the status permits requests. |
| `forbidden_paths` | Every `Disallow` rule seen in `robots.txt`. They always win over `allowed_paths`. |
| `robots_signals` | Content signals published in `robots.txt` (for example `use=reference`). |
| `rate` | `requests_per_minute` and `max_concurrency` ceilings. |
| `polling_window` | When the source may be contacted: `timezone` (IANA), `days` (ISO-8601 weekdays, 1 is Monday), `start` inclusive and `end` exclusive as `HH:MM` local time, no overnight windows. The default for every board is Monday to Friday 08:00-18:00 Europe/Warsaw. Outside it the policy gate sends no request, the scheduler skips the source and a manual run is refused. Absent means no restriction and is reserved for the fake source. |
| `retention` | `raw_body_days` (0 means raw bodies are not kept) and `normalized_history_days`. |
| `attribution` | Link-back requirements. |
| `robots_reviewed_at`, `terms_reviewed_at`, `next_review_at`, `reviewer` | Review audit trail. `null` means it has not happened. |
| `notes` | What is unknown and what the owner must read. |

## Status meanings

- `UNREVIEWED`: no requests may be made.
- `REVIEWING`: fixture and manual research only. No requests.
- `APPROVED`: requests constrained by the effective policy.
- `RESTRICTED`: only the specified discovery or metadata operations.
- `SUSPENDED`: automatic circuit breaker or policy concern. No requests.
- `REVOKED`: no further collection. The retention and deletion workflow begins.

## Rules

- A record becomes an immutable, effective-dated `source_policies` version only through the Sources module (seeded or created by an owner action). Editing these files does not change a running system.
- The values the application uses live in `App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog`, and a test keeps them equal to these files. Change both together. The seeder never replaces an existing policy outside the local and testing environments, so after changing the catalog run `php artisan sources:publish-policy --all` (or give one source code). It publishes a new version only for a source whose policy differs, prints what changed and never touches the kill switch, so a second run reports nothing to publish.
- No source may leave `REVIEWING` without the owner's recorded terms review (`terms_reviewed_at` and `reviewer` set).
- `just_join_it`, `no_fluff_jobs`, `bulldogjob`, and `the_protocol` hold owner-attested `RESTRICTED` policies (`terms_reviewed_at: 2026-12-11`, `reviewer: owner`) with `store_description: false` and `third_party_ai: false`; all remain `enabled: false` by default until the owner enables them in Operations. `pracuj_pl` carries owner review findings (`terms_reviewed_at: 2026-12-11`, `acquisition_method: public_list_pages_deferred`) while remaining `REVIEWING` with `automated_access: false` and no adapter. See `phase0-review.md`.
