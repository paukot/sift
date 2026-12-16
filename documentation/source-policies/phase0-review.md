# Phase 0 source review

Evidence date: 2026-12-11. Only `robots.txt` files were read. Terms of service have not been reviewed for any board.

## Evidence per source

| Source | Sitemap in robots.txt | Content signals | Notable Disallow rules | Terms |
|---|---|---|---|---|
| No Fluff Jobs | None | None | `/api/`, `/posting/` and locale variants, `/pdf/`, `*/job/job/*`, `/not-found*`, `/signal` | Page returned no readable matching text |
| Just Join IT | `/sitemaps/active-jobs.xml` plus six other sitemaps | None | `/api/`, `/oferty-pracy/*,*`, `/profile`, `/admin/`, `/devs`, `/terms-and-privacy-policies` | Own terms path is disallowed in robots.txt |
| the:protocol | `/sitemap_index.xml`, `/sitemaps/CurrentOffers/sitemap_index.xml` | `search=yes`, `ai-train=no`, `use=reference` | `/_next/`, many named AI crawlers | Page returned no readable matching text |
| Bulldogjob | `/sitemap.xml.gz` | None | `/feeds`, `/withSalary,true`, `/salaryBrackets`, `/account`, `/auth` and others | Regulamin page returned 404 |
| Pracuj.pl | `/SiteMaps/CurrentOffers/SiteMapIndexJobOffers.xml` plus `SearchedOffers` indexes | `search=yes`, `ai-train=no`, `use=reference` | `/konto/`, `/L/`, `/l/`, `/mpimages/`, `/oferty-loga-firm/`, asset paths | Not retrieved |

## Interpretation limits

- `Allow` in robots.txt does not waive terms, copyright or database rights.
- `Disallow` is treated as an operational prohibition for this project.
- `ai-train=no` is not `ai-input=no`, but `use=reference` is too ambiguous to assume that sending listings to Gemini is permitted. No `ai-input` signal is published by any board.
- A sitemap is a discovery signal, not a grant to extract, store or send descriptions to a third party.
- The absence of a public API in these files does not prove that no partner API exists.
- Exact sub-rules were not recorded for the No Fluff Jobs locale variants and the Pracuj.pl `/kompendium-hr/`, `/e-pracodawcy/`, `/e-praktyki/` paths. The policy files use stricter, prefix-level entries for them. Re-read robots.txt before building an adapter.

## Recommended first adapter

**Just Join IT, sitemap discovery, restricted metadata mode.**

Reasons:

- It is the only board here that publishes an offers sitemap in robots.txt with no usage content signals, and it has a single clear prohibited API prefix (`/api/`) that the policy gate can enforce.
- Sitemap discovery needs no browser, so the Playwright worker stays out of scope.
- The gate can enforce it with data only: allow `/sitemaps/active-jobs.xml` on `justjoin.it` and `/justjoinit/sitemaps/*` on `public.justjoin.com`, forbid `/api/`, `/profile`, `/admin/`, `/devs`, `/oferty-pracy/*,*`.

Caveats:

- Terms have not been read, and the terms path is disallowed in robots.txt, so the admin must read them manually.
- The sitemap likely gives only URLs and `lastmod`. Titles, employer and salary would need detail-page fetches, which need a separate admin approval. A reduced first slice (URL, lastmod, slug-derived hints) is possible.
- Keep `store_description` and `third_party_ai` false at first.
- Host change: `justjoin.it/sitemaps/active-jobs.xml` now answers HTTP 307 to `public.justjoin.com/justjoinit/sitemaps/active-jobs.xml`. Doc 02 section 3 already names the `public.justjoin.com` URL, and doc 02 section 5 shows a generic example path (`/sitemaps/active-jobs/*.xml`). There is no factual conflict, but both hosts must be in `allowed_hosts` and redirects must be validated on every hop.

Fallback order: the:protocol (clean robots, but `use=reference` limits storage to links and short metadata and needs a separate AI decision), then Pracuj.pl (same signals, larger and more sensitive), then Bulldogjob (sitemap only, `/feeds` and salary routes disallowed), then No Fluff Jobs (no sitemap, API disallowed, unclear detail routes, so manual URL capture or email alerts are the likelier path).

## Open questions for the admin

1. Terms review: read the current terms of each board you want to use, and record the date and your conclusion (`terms_reviewed_at`, `reviewer`). Just Join IT is first.
2. Is detail-page fetching of public offer pages acceptable for Just Join IT, or should the first slice stay at URL, lastmod and slug-derived hints?
3. Should we email the boards to ask about API, partner feed or alert access? This matters most for No Fluff Jobs and Bulldogjob.
4. Is any metadata storage (salary in particular) acceptable for the boards with `use=reference`?
5. Is sending any source text to Gemini acceptable, as a separate decision per board?

## Phase 0 exit gate

**Not satisfied.** It requires a human terms review and the admin's approval of the first source. Until then every board stays `REVIEWING` and the system makes zero network requests to these hosts.

## Phase 2 outcome

### Just Join IT (`just_join_it`)

- **Decision & status:** Moved from `REVIEWING` to `RESTRICTED` (`acquisition_method: sitemap_then_public_page`), with `terms_reviewed_at: 2026-12-11` and `reviewer: admin` (admin reviewed and accepted terms for personal use; `/terms-and-privacy-policies` remains disallowed in `robots.txt` and was not fetched by tooling).
- **Channel & bounds:** Sitemap discovery via `/sitemaps/active-jobs.xml` and `/sitemaps/active-jobs/*` (307 redirects to `public.justjoin.com/justjoinit/sitemaps/*` validated per hop), followed by light public offer-page detail fetches (`/job-offer/*`) for new and stale in-scope offers (`max_fetches_per_run: 40`, `recheck_after_days: 3`, 2 rpm, concurrency 1, Mon-Fri 08:00-18:00 `Europe/Warsaw`). No official API exists; `/api/` is forbidden.
- **Data minimization:** `store_raw_body`, `store_description`, `display_description_locally`, and `third_party_ai` all remain `false`; only normalized metadata, canonical URLs, and description hashes are retained. Source stays `enabled: false` in seeders until enabled by the admin.

### No Fluff Jobs (`no_fluff_jobs`)

- **Decision & status:** Moved from `REVIEWING` to `RESTRICTED` (`acquisition_method: public_list_pages`), with `terms_reviewed_at: 2026-12-11` and `reviewer: admin` (admin attestation for personal use; `robots.txt` re-verified 2026-12-15 with all 13 `Disallow` rules intact).
- **Channel & bounds:** SSR public list pages on `nofluffjobs.com` for confirmed slugs (`/pl/php`, `/pl/laravel`, `/pl/typescript`, `/pl/playwright`, `/pl/testing`, `/pl/javascript` and cumulative `?page=*`), inline card parsing excluding recommendations ("Mogą Cię też zainteresować") and ignoring embedded `serverApp-state` transfer JSON. No detail fetch (`requiresDetailFetch: false`; `/pl/job/*` not allowlisted), 2 rpm, concurrency 1, Mon-Fri 08:00-18:00 `Europe/Warsaw`, higher missing-run thresholds (`stale_after: 3`, `removed_after: 6`).
- **Data minimization:** `published_at`, `store_raw_body`, `store_description`, `display_description_locally`, and `third_party_ai` stay off; hidden salaries stay `NULL`. Source stays `enabled: false` in seeders until enabled by the admin.

### Bulldogjob (`bulldogjob`)

- **Decision & status:** Moved from `REVIEWING` to `RESTRICTED` (`acquisition_method: public_list_pages`), with `terms_reviewed_at: 2026-12-11` and `reviewer: admin` (admin attestation for personal use; `robots.txt` re-verified 2026-12-15 with all 11 `Disallow` rules intact).
- **Channel & bounds:** SSR public skill list pages (`/companies/jobs/s/skills,PHP`, `skills,Laravel`, `skills,TypeScript`, `skills,Playwright`, `skills,JavaScript`) parsed inline from `<script id="__NEXT_DATA__">` `props.pageProps.jobs` only (ignoring `__APOLLO_STATE__`, `/feeds`, `/sitemap.xml.gz`, `/withSalary,true`, `/salaryBrackets`, and `/account`). No detail fetches (`requiresDetailFetch: false`), 2 rpm, concurrency 1, Mon-Fri 08:00-18:00 `Europe/Warsaw`, list-scoped thresholds (`stale_after: 3`, `removed_after: 6`).
- **Data minimization:** `published_at`, `store_raw_body`, `store_description`, `display_description_locally`, and `third_party_ai` stay off; hidden or absent salaries stay `NULL`. Source stays `enabled: false` in seeders until enabled by the admin.

### the:protocol (`the_protocol`)

- **Decision & status:** Moved from `REVIEWING` to `RESTRICTED` (`acquisition_method: sitemap_then_public_page`), with `terms_reviewed_at: 2026-12-11` and `reviewer: admin` (admin attestation respecting `Content-Signal: search=yes, ai-train=no, use=reference` and EU Directive 2019/790 Article 4 TDM reservation).
- **Channel & bounds:** Walks `/sitemaps/CurrentOffers/sitemap_index.xml` on `theprotocol.it` into sitemap parts on `static.theprotocol.it` (~5,900 offer URLs `/szczegoly/praca/{slug},oferta,{guid}` without `lastmod`), scopes offers via keyword match on the slug, and fetches light public detail pages (`max_fetches_per_run: 40`, `recheck_after_days: 3`, `4 MiB` sitemap cap, 2 rpm, concurrency 1, Mon-Fri 08:00-18:00 `Europe/Warsaw`) reading required JSON-LD `JobPosting` and optional `__NEXT_DATA__` `props.pageProps.offer`.
- **Data minimization:** `store_raw_body`, `store_description`, `display_description_locally`, and `third_party_ai` stay `false`; only normalized metadata and `description_hash` digests are retained. Source stays `enabled: false`.

### Pracuj.pl (`pracuj_pl`)

- **Decision & status:** Remains `REVIEWING`, `enabled: false`, `automated_access: false`, `acquisition_method: public_list_pages_deferred` with `terms_reviewed_at: 2026-12-11` and `reviewer: admin`. No adapter implemented in Phase 2.
- **Findings & deferral:** `/praca/php;kw` answered HTTP 200 through Cloudflare embedding `__NEXT_DATA__` (`groupedOffers`/`offers`), and sitemaps exist under `/SiteMaps/CurrentOffers/SiteMapIndexJobOffers.xml`, while `robots.txt` declares `use=reference`, Article 4 TDM reservation, and an extensive named AI-crawler blocklist. Any challenge/403 must stop collection with no evasion; adapter work stays deferred until admin confirms a metadata-only scope.

### Phase 2 summary matrix

| Board | Method found | Policy status | Adapter implemented | Notes |
|---|---|---|---|---|
| `just_join_it` | Sitemap index + parts (307 to `public.justjoin.com`) + public `/job-offer/*` | `RESTRICTED` (disabled) | `JustJoinItAdapter` | Two-stage; `recheck_after_days=3`, no description prose |
| `no_fluff_jobs` | SSR public list cards `/pl/{slug}` (`?page=*`), inline DOM | `RESTRICTED` (disabled) | `NoFluffJobsAdapter` | Inline-only; `published_at` denied, `stale=3` / `removed=6` |
| `bulldogjob` | SSR skill pages `/companies/jobs/s/skills,{Skill}` (`__NEXT_DATA__`) | `RESTRICTED` (disabled) | `BulldogjobAdapter` | Inline-only; `published_at` denied, `stale=3` / `removed=6` |
| `the_protocol` | Sitemap index + `static.theprotocol.it` parts + `/szczegoly/praca/*` | `RESTRICTED` (disabled) | `TheProtocolAdapter` | Two-stage JSON-LD + optional `__NEXT_DATA__`, `use=reference` |
| `pracuj_pl` | Public list SSR `__NEXT_DATA__` / sitemaps (deferred) | `REVIEWING` (disabled) | None | Deferred pending explicit metadata-only scope confirmation |
