# Source feasibility and compliance

> **Current regime: owner-controlled collection ([ADR-0011](../adr/0011-owner-controlled-collection.md), 2026-12-16).** Sift is the owner's personal tool, so the compliance gating described in the rest of this document no longer applies to the five boards. Every board is `APPROVED` with a host-wide allowlist (`/*`) that refuses only login, registration, account and apply pages, and every permission (descriptions, raw pages, third-party AI, every metadata field) is granted. Review dates no longer stop collection. What the owner controls in **Settings → Job search**, each change published as a new policy version: the request rate (1-30 per minute, default 6) and concurrency (1-5, default 1) per board, the collection window (days, hours, timezone or "any time", for all boards or per board; default Monday to Friday 08:00-18:00 Europe/Warsaw), and how long fetched pages are kept (0-90 days, default 7). What still holds without exception: the policy gate checks every request, the kill switch and circuit breaker work as before, and a challenge, CAPTCHA, login wall or HTTP 403 stops the source (section 8). Sift never solves CAPTCHAs, uses stealth or fingerprint plugins, or rotates proxies. Sections 1-7 and 10 are kept as the original review and the reasoning to return to if Sift is ever used by anyone else.

## 1. Executive finding

The five target boards are technically plausible inputs, but none should be treated as a guaranteed stable public API. The realistic design is a replaceable adapter per source and an explicit compliance gate before any automated network access.

A public page, sitemap, or browser-visible JSON response is not automatically permission to collect, retain, republish, or send its contents to an AI provider. `robots.txt` is an important operational signal but is not a complete license or legal determination. Terms, database rights, copyright, personal-data processing, and technical access controls still matter.

For a private low-volume tool, risk is lower than for a public commercial aggregator, but it is not zero. EU database law can protect substantial investment in obtaining or presenting database content; see the [EU Database Directive](https://eur-lex.europa.eu/eli/dir/1996/9/2019-06-06). GDPR also applies when collected content contains identifiable personal data. Obtain legal advice before public release or systematic republication.

## 2. Required acquisition priority

Every adapter must use the first permitted option available:

1. Documented official API or partner feed.
2. Official RSS/Atom feed or public sitemap intended for discovery.
3. User-authorized export, saved-search email, or link submission.
4. Low-rate retrieval of permitted public pages.
5. Browser rendering with Playwright only when public-page automation is permitted and ordinary HTTP cannot obtain the page.
6. Disabled adapter with manual URL capture when permission is unclear.

Never use login automation, private credentials, CAPTCHA solving, proxy rotation, fingerprint spoofing, or an endpoint specifically disallowed by the source.

## 3. Research snapshot, 2026-12-11

| Source | Observed public signal | Initial recommendation | Key risk |
|---|---|---|---|
| No Fluff Jobs | [`robots.txt`](https://nofluffjobs.com/robots.txt) allows the root generally but disallows `/api/`, multiple posting paths, PDF paths, and a job-path pattern. | Disabled until route-by-route terms review. Do not use `/api/`. Test whether a permitted discovery page or official alert/export can supply metadata. | Ambiguous job-detail path restrictions and no confirmed public developer API. |
| Just Join IT | [`robots.txt`](https://justjoin.it/robots.txt) declares an [active-jobs sitemap](https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml), while disallowing `/api/`, profile, and several other paths. | Sitemap may be used for discovery only after terms review. Fetch details only through permitted public routes. Never rely on `/api/`. | Sitemap discovery does not grant storage or detail-page extraction rights. |
| the:protocol | [`robots.txt`](https://theprotocol.it/robots.txt) allows general access and publishes `search=yes`, `ai-train=no`, `use=reference`; named AI training crawlers are blocked. | Treat as reference/search use only unless terms grant more. Store minimal metadata and source links by default. Require a separate decision before Gemini submission. | Content signals constrain AI use and do not explicitly grant full-content reuse. |
| Bulldogjob | [`robots.txt`](https://bulldogjob.pl/robots.txt) lists a sitemap but disallows `/feeds` and several account/search routes. | Do not use `/feeds`. Review terms and sitemap/public listing routes; use low-rate HTTP only if allowed. | No confirmed public developer API; feed path is explicitly disallowed. |
| Pracuj.pl | [`robots.txt`](https://www.pracuj.pl/robots.txt) currently mirrors the:protocol content signals: `search=yes`, `ai-train=no`, `use=reference`. | Begin with links and short factual metadata only after terms review. Keep full descriptions and Gemini off by default. | Large general market, content/database rights, personal-data risk, and AI-use restrictions. |

### Phase 2 acquisition findings per board

These were the reviewed restrictions until ADR-0011. The channels are unchanged; the restrictions on pages, descriptions, raw bodies and AI no longer apply, and the rate and window come from Settings.

- **Just Join IT (`just_join_it`):** Approved `RESTRICTED` (`sitemap_then_public_page`, disabled by default). Sitemap index redirects 307 to `public.justjoin.com`, followed by public `/job-offer/*` pages for new and stale (`recheck_after_days: 3`) in-scope categories (`php`, `javascript`, `testing`), keeping descriptions, raw bodies, and third-party AI disabled.
- **No Fluff Jobs (`no_fluff_jobs`):** Approved `RESTRICTED` (`public_list_pages`, disabled by default). Confirmed public list slugs (`/pl/php`, `/pl/laravel`, `/pl/typescript`, `/pl/playwright`, `/pl/testing`, `/pl/javascript` with `?page=*`) yield inline HTML cards without touching `/api/` or `/posting/`; recommendations and `published_at` stay excluded, with list thresholds `3` / `6`.
- **Bulldogjob (`bulldogjob`):** Approved `RESTRICTED` (`public_list_pages`, disabled by default). Public skill list pages (`/companies/jobs/s/skills,{Skill}`) embed complete listing cards inside `<script id="__NEXT_DATA__">` (`props.pageProps.jobs`); `__APOLLO_STATE__`, `/feeds`, and salary-filter routes are never touched, with list thresholds `3` / `6`.
- **the:protocol (`the_protocol`):** Approved `RESTRICTED` (`sitemap_then_public_page`, disabled by default). Walks `/sitemaps/CurrentOffers/sitemap_index.xml` into `static.theprotocol.it` offer sitemaps filtered by slug keywords before light `/szczegoly/praca/*` public detail fetches (JSON-LD `JobPosting` + optional `__NEXT_DATA__`), honoring `use=reference` and Article 4 with zero description/AI storage.
- **Pracuj.pl (`pracuj_pl`):** Remains `REVIEWING` (`public_list_pages_deferred`, `enabled: false`, `automated_access: false`). `/praca/php;kw` returned HTTP 200 with `__NEXT_DATA__` (`groupedOffers`/`offers`) and sitemaps exist, while `robots.txt` declares `use=reference` and blocks named AI crawlers; adapter implementation is deferred pending explicit metadata-only scope clearance.

### Interpretation limits

- “Allow” in `robots.txt` does not waive terms, copyright, or database rights.
- “Disallow” is treated as an operational prohibition for this project even if it may not itself be legally binding.
- `ai-train=no` is not the same as `ai-input=no`, but `use=reference` is too ambiguous to assume that sending full listings to Gemini is authorized.
- Search engines receiving permission does not imply that a personal application may republish complete descriptions.
- The absence of a discovered API is not proof that no partner API exists. Contact each board if reliable long-term access matters.

## 4. Source onboarding checklist

A source cannot move to `enabled` until a dated policy record answers:

- What current terms govern job seekers and automated access?
- Does an official API, feed, sitemap, export, or alert exist?
- Which paths are allowed and disallowed by `robots.txt`?
- Is automated retrieval expressly allowed, prohibited, or unclear?
- May title, employer, salary, technologies, description, and publication dates be stored?
- May full descriptions be displayed locally?
- May source text be sent to Gemini or another processor?
- What attribution and link-back are required?
- What maximum polling rate and concurrency are acceptable?
- How quickly must removed data be refreshed or deleted?
- Does the content contain recruiter names, email addresses, or other personal data that should be dropped?
- Who reviewed the decision, and when is the next review?

Statuses:

- `UNREVIEWED`: no requests may be made.
- `REVIEWING`: fixture/manual research only.
- `APPROVED`: requests constrained by the effective policy.
- `RESTRICTED`: only specified discovery or metadata operations.
- `SUSPENDED`: automatic circuit breaker or policy concern.
- `REVOKED`: no further collection; retention/deletion workflow begins.

## 5. Policy configuration

Each source policy is data, not code: an immutable, effective-dated version built by `BoardPolicyCatalog` from the owner's settings and recorded per board in `documentation/source-policies/*.yaml` at the defaults. Since ADR-0011 a board's policy reads, in short:

```yaml
source: just_join_it
status: APPROVED
acquisition_method: sitemap_then_public_page
allowed_paths:
  - host: justjoin.it
    path: /*
  - host: public.justjoin.com
    path: /*
forbidden_paths:          # login, account and apply pages only
  - /login
  - /account
  - '*/apply'
permissions:              # all granted
  store_description: true
  third_party_ai: true
rate:                     # Settings, per board
  requests_per_minute: 6
  max_concurrency: 1
polling_window:           # Settings: shared, per board, or "any time"
  timezone: Europe/Warsaw
  days: [1, 2, 3, 4, 5]
  start: '08:00'
  end: '18:00'
retention:
  raw_body_days: 7        # Settings, 0-90
  normalized_history_days: 730
```

A change to the rate, window or retention in Settings publishes the next version of the affected boards. The runtime still rejects a request that violates the effective policy (another host, a forbidden path, over the rate, outside the window, a disabled source), even if an adapter tries to issue it.

## 6. Minimal-data strategy

Not applied to the five boards since ADR-0011, which stores whatever the adapters read. Kept for a source whose use is unclear. Where full-content use is unclear, store only:

- source identifier and canonical URL;
- factual title, company, location, work mode, seniority, contract, salary, and technology labels when permitted;
- first/last seen timestamps;
- hashes that detect change without retaining text;
- extraction provenance and confidence;
- a short excerpt only when expressly permitted.

Always link to the source for the complete offer. Do not cache logos or images without permission.

## 7. AI-specific rule

Since ADR-0011 every board's policy permits third-party AI; the steps below (minimised input, removed personal data, recorded provenance, deletion) still apply to every summary.

Gemini processing is a distinct purpose and outbound disclosure. `store_description_allowed=true` must not imply `third_party_ai_allowed=true`.

Before sending text:

1. Confirm the source policy permits third-party processing.
2. Remove recruiter names, emails, phone numbers, and unrelated personal data.
3. Send only the fields required for the summary.
4. Configure provider retention/data-use settings appropriately.
5. Record provider, model, prompt, input hash, and source-policy version.
6. Delete or invalidate derived summaries when source text is deleted.

## 8. Technical behavior on resistance

Stop the source run and open an incident when any of these occurs:

- HTTP 401/403/429 outside the known rate policy;
- CAPTCHA or bot-challenge page;
- required login or consent that automation cannot lawfully complete;
- unexpected redirect to an access-control system;
- robots/terms policy change;
- more than the configured parser-failure threshold;
- repeated empty results while the public site still shows offers.

Do not respond by increasing concurrency, changing identity, or adding stealth plugins.

## 9. Safe fallback channels

If automated collection is not approved, retain product value through:

- manual “add listing URL” with user-provided notes;
- bookmarklet or browser extension in a later phase, operating only on pages the user opens and only where terms allow;
- import of user-requested exports;
- parsing saved-search emails delivered to an address controlled by the user, subject to the email and source terms;
- source-native alerts that link back into a manual triage queue.

These options should be considered before abandoning a source or attempting brittle browser automation.

## 10. Review cadence and audit

Since ADR-0011 reviews are not a gate and `next_review_at` is 2099-12-31; the audit points (policy version per run, suspension, deletion) still hold.

- Re-check robots and terms at least quarterly and before every adapter rewrite.
- Store the exact reviewed URLs, date, reviewer, conclusion, and content hash where permitted.
- Alert when `next_review_at` expires.
- Keep every collection run tied to the effective policy version.
- Provide one-click source suspension and queued-job cancellation.
- Support deletion of raw records, descriptions, snapshots, AI summaries, search copies, and cached payloads by source/date range.

## 11. Sources

- [No Fluff Jobs robots.txt](https://nofluffjobs.com/robots.txt)
- [Just Join IT robots.txt](https://justjoin.it/robots.txt)
- [Just Join IT active-jobs sitemap index](https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml)
- [the:protocol robots.txt](https://theprotocol.it/robots.txt)
- [Bulldogjob robots.txt](https://bulldogjob.pl/robots.txt)
- [Pracuj.pl robots.txt](https://www.pracuj.pl/robots.txt)
- [Directive 96/9/EC on the legal protection of databases](https://eur-lex.europa.eu/eli/dir/1996/9/2019-06-06)
- [IAPP overview of web scraping in the EU](https://iapp.org/news/a/the-state-of-web-scraping-in-the-eu)

This document is an engineering risk assessment, not legal advice. External content was rephrased for compliance with licensing restrictions.
