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
- No source may leave `REVIEWING` without the owner's recorded terms review (`terms_reviewed_at` and `reviewer` set).
- All five records currently have `terms_reviewed_at: null`. Only `robots.txt` evidence exists. See `phase0-review.md`.
