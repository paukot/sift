# Sift

Sift is a personal, self-hosted job-search intelligence application (the owner's account, plus members the owner creates) designed to run locally (with `lerd`) or on a personal machine behind Tailscale.

It replaces manual tab-checking across Polish and remote tech job boards with policy-gated ingestion, deterministic search presets, cross-source vacancy deduplication, and a private application workflow.

## What Sift Does

- **Policy-gated source ingestion:** Every board has a versioned, inspectable policy (`documentation/source-policies/*.yaml` and `BoardPolicyCatalog`), enforced before every HTTP request (`PolicyGate`, `PolicyEnforcingHttpClient`), with rate/concurrency limits and a collection window you set in Settings, circuit breakers, an immediate kill switch and a hard stop on any challenge or CAPTCHA. Sift is for personal use, so every board is approved for every page except login, account and apply pages ([ADR-0011](documentation/adr/0011-owner-controlled-collection.md)).
- **Supported boards:**
  - `just_join_it` — Just Join IT (official active-jobs sitemap + public offer pages)
  - `no_fluff_jobs` — No Fluff Jobs (public list pages, inline cards)
  - `bulldogjob` — Bulldogjob (public skill list pages, inline `__NEXT_DATA__`)
  - `the_protocol` — the:protocol (`CurrentOffers` sitemap + keyword-filtered public offer pages)
  - `pracuj_pl` — Pracuj.pl (public keyword list pages, inline `__NEXT_DATA__` `groupedOffers`)
  - `fake_source` — fixture-only local/testing source (excluded in production)
  All five real boards ship **disabled by default** (`enabled=false`) until explicitly switched on in `/operations/sources`.
- **Canonical normalization & taxonomy:** Parses listings into normalized titles, employers, locations, work modes, seniorities, contracts, technologies, and minor-unit salaries without storing raw HTML bodies or descriptions when policies disallow them.
- **Deterministic matching & ranked feed (`/feed`):** Versioned search presets (`/presets`) with hard gates, weighted scoring, match explanations, and fast projected feed reads (`cluster_feed_items`). Presets are managed in a form: saving creates and activates a new immutable version, any earlier version can be activated again from the history, and switching a preset off or archiving it takes its matches out of the feed. An archived preset cannot be switched back on; duplicate it to get a working copy.
- **Cross-source deduplication (`/duplicates`):** Bounded blocking keys (`listing_blocking_keys`) and conservative pure integer similarity scoring (`similarity-1`) collapse confirmed cross-board copies into one vacancy row while never deleting listings, snapshots, evaluations, or immutable workflow history. Multi-member clusters can be reviewed (`Same` / `Different` / `Skip`) or split (`/clusters/{cluster}`).
- **Optional AI summaries (`/summaries`):** Off by default. Sends a listing to Gemini only when its source policy permits both description storage and third-party AI, which every board's policy does since ADR-0011 (ADR-0008); a summary still needs a description the board's adapter reads. Without a Gemini key, a vacancy shows the start of its description instead, where the policy allows showing it.
- **Analytics (`/analytics`):** Market, salary, source-coverage, funnel and data-quality dashboards from daily facts built from snapshot history, counted per vacancy or per posting, with CSV/JSON exports (ADR-0009).
- **Private job workflow & Operations UI:** Track statuses (`New`, `Shortlisted`, `Applied`, etc.), notes, tags, follow-up dates, quarantine records (`/operations/quarantine`), and source health (`/operations/sources`).
- **Company blacklist (`/settings/blocked-companies`):** A blocked company is still collected, but hidden from the Feed, Listings and Dashboard and never alerted. "Show blocked" reveals it, and unblocking restores everything at once.

## Stack

- **Backend:** PHP 8.5, Laravel 13, Laravel Horizon, PostgreSQL, Redis
- **Frontend:** Inertia.js, React 19, TypeScript, Tailwind CSS v4, Vite 8
- **Architecture:** Modular monolith under `app/Modules/` (`Sources`, `Ingestion`, `Listings`, `Taxonomy`, `Deduplication`, `Matching`, `Workflow`, `Operations`, `Notifications`, `Summaries`, `Analytics`), verified with PHPStan level 8 and Deptrac.

## Requirements

- **With `lerd` (recommended local workflow):** `lerd` managing PHP 8.5, Node 26, PostgreSQL (`lerd-postgres`), Redis (`lerd-redis`), and nginx (as configured in `.lerd.yaml`).
- **Without `lerd`:** PHP 8.3+ (8.5 recommended) with PostgreSQL and Redis extensions, Composer, Node 22+ / npm, PostgreSQL, and Redis.

## Local Setup

1. **Install dependencies**

   ```bash
   composer install
   npm install --ignore-scripts
   ```

2. **Configure environment**

   ```bash
   cp .env.example .env
   lerd php artisan key:generate   # or: php artisan key:generate
   ```

   Adjust `DB_*`, `REDIS_*`, `APP_URL`, and per-source variables (`SIFT_*`) in `.env` as needed. `.env.example` defaults to `DB_HOST=lerd-postgres`, `DB_DATABASE=sift`, `REDIS_HOST=lerd-redis`, and `QUEUE_CONNECTION=redis`.

3. **Migrate and seed**

   ```bash
   lerd php artisan migrate
   lerd php artisan db:seed
   ```

   `DatabaseSeeder` runs `OwnerSeeder`, `SourceSeeder`, `TaxonomySeeder`, and `PresetTemplateSeeder` idempotently.

   - In `local` and `testing`, when `OWNER_PASSWORD` is empty, `OwnerSeeder` defaults to `owner@sift.test` / `password`.
   - Outside `local` and `testing`, `OWNER_PASSWORD` **must** be set in `.env` or seeding throws.

4. **Build or watch frontend assets**

   ```bash
   npm run build
   # or during active frontend work:
   npm run dev
   ```

5. **Run workers & scheduler**

   ```bash
   lerd php artisan horizon
   lerd php artisan schedule:work
   ```

   With `lerd`, workers (`horizon`, `vite`, `schedule`) can also be started through lerd's project worker setup.

## Operating Sources & Common Commands

```bash
# Publish policy updates from BoardPolicyCatalog into source_policies (idempotent)
lerd php artisan sources:publish-policy --all

# Sync the canonical taxonomy dictionary
lerd php artisan taxonomy:sync

# Dry-run discovery and normalization checks without writing listings (requires enabled + permitted source)
lerd php artisan sources:probe fake_source --limit=5

# Trigger an immediate manual poll (or omit --now to queue on Horizon)
lerd php artisan sources:poll fake_source --now

# Deduplication & feed maintenance
lerd php artisan clusters:backfill
lerd php artisan dedup:scan --chunk=200
lerd php artisan dedup:status
lerd php artisan feed:rebuild

# Analytics facts: queue what is due (also scheduled hourly), or recalculate history
lerd php artisan analytics:build
lerd php artisan analytics:rebuild 2026-12-01 2026-12-16

# AI summaries sweep (also scheduled every five minutes)
lerd php artisan summaries:dispatch

# Export one user's workflow history
lerd php artisan workflow:export <user-id>
```

Before enabling a real board in production/local dev:

1. Run `sources:publish-policy --all` after any catalog update.
2. Open `/operations/sources` to inspect policy status, rate limit, and collection window. Hover any badge, or open "What these labels mean", for what it says.
3. Enable a board there (or run `sources:probe <code>` first). Boards only run inside the collection window, `Mon–Fri 08:00–18:00 Europe/Warsaw` unless you change it in Settings.

Operations (see the [runbooks](documentation/runbooks.md)):

```bash
lerd php artisan retention:purge
lerd php artisan sources:revoke <source> --reason="..."
lerd php artisan backup:create        # needs SIFT_BACKUP_KEY
lerd php artisan backup:verify
lerd php artisan ops:preflight
lerd composer deploy                  # production only
```

## Settings

Search terms per board, run intervals, the Gemini key and limits, and the Discord bot token and test mode are edited on **Settings** (`/settings`). A value saved there replaces the one from `.env` and applies from the next run, without restarting workers. Secrets are stored encrypted with `APP_KEY` and are never shown again.

Settings also holds what limits collection, each change published as a new policy version of the boards (shown as `vN` on Sources health):

- **Your timezone**: every time in the app is shown in it. The collection window's timezone moves with it while the two are the same.
- **Collection window**: the days and hours, and timezone, in which boards may be asked, or "Any time". Default Monday to Friday 08:00–18:00 Europe/Warsaw. Each board can turn on its own window instead.
- **Requests per minute** (1–30, default 6) and **requests at the same time** (1–5, default 1), per board.
- **Days to keep fetched pages** (0–90, default 7), for debugging a board whose pages changed.

To move values you already have in `.env` into the app, run this once, then delete the lines it names:

```bash
lerd php artisan settings:import-env
```

Database credentials, `APP_KEY` and the backup settings stay in `.env`: you need them to reach or restore the database itself.

**Run now** on **Sources health** works outside a board's polling hours, once every 10 minutes per board. Scheduled polls and `sources:poll` keep to the hours, and the request rate limit, the kill switch and the circuit breaker apply to every run.

## Discord Notifications

Sift alerts you through a **channel** you add on **Notifications**. There are two kinds, and only one needs a bot:

| Channel | Needs a bot token? | Messages arrive in |
| --- | --- | --- |
| Private Server Webhook | No | a text channel of your Discord server |
| Discord Bot DM | Yes | your direct messages |

**Before either one:** open **Settings → Discord**, turn off **Test mode: send nothing to Discord** and save. Local installs have it on by default, so Sift only pretends to send.

### Webhook (the quickest)

1. In Discord, on a server you manage, open the text channel's settings → **Integrations** → **Webhooks** → **New Webhook** → **Copy Webhook URL**. Making your own server for this takes a minute.
2. In Sift, open **Notifications** → **Add Discord channel**, name it, choose **Private Server Webhook**, paste the URL and press **Create channel**.

Anyone who has the URL can post to that channel, so treat it like a password.

### Direct messages from a bot

1. Open the [Discord Developer Portal](https://discord.com/developers/applications) → **New Application** and give it a name.
2. Open its **Bot** page → **Reset Token** and copy the token. Discord shows it only once.
3. In Sift, paste it into **Settings → Discord → Bot token** and save. Only the owner does this; everyone's DMs are sent by the same bot.
4. Add the bot to a server you are in: **OAuth2 → URL Generator**, tick the `bot` scope, open the generated address and pick the server. It needs no permissions and no privileged intents.
5. In that server's privacy settings, allow **Direct Messages** from server members, or Discord rejects the bot's message.
6. Copy your user ID: **User Settings → Advanced → Developer Mode** on, then right-click your name → **Copy User ID**.
7. In Sift, open **Notifications** → **Add Discord channel**, name it, choose **Discord Bot DM**, paste the ID and press **Create channel**.
8. The bot sends you a 6-character code. Enter it on the channel within 15 minutes, or ask for a new one.

### Check it and choose what to receive

- **Settings → Discord → Send test message** sends to each of your enabled, verified channels and says which failed and why.
- A channel alone sends no alerts. On **Notifications**, add a **notification rule**: which preset, the minimum score and when to deliver.
- Alerts are delivered by the workers, so `horizon` and `schedule:work` must be running (step 5 of Local Setup).

To configure the same from `.env` instead, set `SIFT_FAKE_DISCORD=false` and `SIFT_DISCORD_BOT_TOKEN=`.

**Gemini is separate and optional.** Notifications work without it. For AI summaries, create an API key in [Google AI Studio](https://aistudio.google.com/apikey), save it on **Settings** and switch AI on under **AI summaries**.

## Single-Laptop Tailscale Deployment Notes

When serving Sift on a personal host behind Tailscale (`documentation/docs/09-security-operations-and-deployment.md`):

- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<machine>.<tailnet>.ts.net`
- Configure `TRUSTED_PROXIES=127.0.0.1,::1` (or your reverse-proxy address)
- Set `SESSION_SECURE_COOKIE=true` and a strong `OWNER_PASSWORD`
- Set `SIFT_FAKE_GEMINI=false` and `SIFT_FAKE_DISCORD=false`; add the Gemini key and Discord bot token on **Settings** only if you use those features
- Keep real boards disabled until you explicitly choose to enable each one in `/operations/sources`
- Set `SIFT_BACKUP_KEY` (and `SIFT_BACKUP_PATH` on another disk), keep a copy of the key elsewhere, and deploy with `composer deploy`

## Testing & Verification

Tests use the separate `sift_testing` database (see `phpunit.xml`) and enforce `Http::preventStrayRequests()` so no test hits live job boards. **Never run `migrate:fresh` or `migrate:rollback` against the development `sift` database.**

```bash
lerd php artisan test --compact
lerd php vendor/bin/pint --dirty --format agent
lerd php vendor/bin/phpstan analyse --memory-limit=1G
lerd php vendor/bin/deptrac analyse
npm run typecheck && npm run build
```

## Documentation Map

- Architecture & product specifications: [documentation/docs/](documentation/docs/)
- Delivery roadmap & phase exit outcomes: [documentation/docs/10-delivery-roadmap.md](documentation/docs/10-delivery-roadmap.md)
- Acceptance criteria: [documentation/docs/12-acceptance-criteria.md](documentation/docs/12-acceptance-criteria.md)
- Agent & engineering rules: [CLAUDE.md](CLAUDE.md) and [documentation/docs/11-agent-development-guide.md](documentation/docs/11-agent-development-guide.md)
- Architecture decision records: [documentation/adr/README.md](documentation/adr/README.md)
- Runbooks: [documentation/runbooks.md](documentation/runbooks.md)
- Release report: [documentation/release-report.md](documentation/release-report.md)
- Per-board source policy drafts: [documentation/source-policies/README.md](documentation/source-policies/README.md)
