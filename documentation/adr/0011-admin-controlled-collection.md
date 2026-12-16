# ADR-0011: Admin-controlled collection

- Status: Accepted
- Date: 2026-12-16
- Supersedes: the restrictive parts of [ADR-0003](0003-policy-gated-source-adapters.md) (review statuses as a gate, narrow path allowlists, robots-derived limits, metadata, description and AI denials). The policy gate, immutable policy versions and the stop on challenges stay.

## Context

Sift is a personal job-board aggregator used by one admin for their own job search. ADR-0003 treated every board as a third party whose terms had to be reviewed before any page, field or use was allowed, and the policies that followed were narrow: one list page per configured skill, no job pages on some boards, no descriptions, no raw pages, no third-party AI, a two-requests-a-minute rate and a hard-coded Monday to Friday 08:00-18:00 Europe/Warsaw window.

That made Sift harder to use than the admin wants. Every new skill needed a new policy version, a board's job pages could not be read to fill in missing details, a parser that broke left nothing to debug, and the admin could not change the hours or the pace without editing code.

The admin decided that, because Sift is for personal use, the compliance gating goes away. What stays are the limits that protect the boards and Sift itself from breaking, not from being used.

## Decision

1. **Every board is `APPROVED`.** Review statuses no longer gate collection. The recorded review dates stay on the policy for history; `next_review_at` is set far in the future (2099-12-31) so the gate's expiry check, which still exists for other statuses and old versions, never fires on its own.
2. **Host-wide allowlists.** A board's policy allows `/*` on each of its hosts. `forbidden_paths` lists only login, registration, account and apply pages (`/login`, `/auth`, `/account`, `/konto`, `*/apply`, `*/aplikuj` and the like, plus a board's own employer or candidate areas), so Sift never touches anything tied to a sign-in. Robots signals stay on the record as evidence; they gate nothing.
3. **All permissions granted.** `store_raw_body`, `store_description`, `display_description_locally`, `third_party_ai` and every metadata field, `published_at` included, are allowed. Whether a description is actually read is up to each adapter.
4. **The admin sets the limits in Settings**, and each change is published as a new immutable policy version of the affected boards, so the gate enforces it from the next request and the history shows when it changed:
   - *Requests per minute* (1-30, default 6) and *requests at the same time* (1-5, default 1), per board.
   - A *collection window* for all boards (days, start, end, timezone, or "any time"), which a board may override with its own window. The default is Monday to Friday 08:00-18:00 Europe/Warsaw. The window's timezone follows the admin's timezone while the two are the same.
   - *Days to keep fetched pages* (0-90, default 7), so a board whose pages changed can be debugged.
5. **What does not change.** The policy gate (`PolicyGate`, `PolicyEnforcingHttpClient`) still checks every request against the hosts, forbidden paths, rate, window and kill switch. The kill switch, the circuit breaker and the challenge detector work as before. A challenge, CAPTCHA, login wall or HTTP 403 stops the source. Sift never solves CAPTCHAs, uses stealth or fingerprint plugins, defeats bot checks or rotates proxies. A failed or blocked run still never marks listings as removed.

`BoardPolicyCatalog` builds every board's terms from these settings. `documentation/source-policies/*.yaml` records the terms at the default settings, and `SourcePolicyDraftParityTest` keeps the two equal.

## Consequences

### Positive

- The admin controls when and how fast each board is asked, without code changes.
- New search terms need no policy change; adapters can read job pages to fill gaps.
- Raw pages are kept for a week, so parser breakage can be investigated.
- Every limit change is still an auditable policy version.

### Negative

- Sift no longer encodes the boards' published preferences (robots content signals, AI reservations). Respecting them is the admin's own decision.
- A higher rate or an "any time" window makes a block more likely; the circuit breaker and challenge stop remain the safety net.
- Descriptions and raw pages take more storage; retention settings bound it.

## Alternatives considered

- Keep the reviewed allowlists and only make the window configurable: rejected, because every new term or detail fetch would still need a policy version.
- Drop the policy gate entirely: rejected, because the rate, the window, the kill switch and the account-page denylist still need one enforcement point.
- Rotate proxies or evade challenges to collect more: rejected outright.

## Revisit when

Sift is used by anyone other than its admin, or is run as a service: the restrictive review of ADR-0003 then applies again. ([ADR-0012](0012-multiple-personal-accounts.md) adds a second personal account; the admin keeps sole control of collection.)
