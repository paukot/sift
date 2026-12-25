# Sift

Sift is a self-hosted job-search tool for Polish and remote tech jobs. It reads several job boards for you, merges the copies of the same vacancy, ranks what is left against what you are looking for, and keeps track of what you have done about each one.

It is built for personal use: one admin who runs it, plus any members the admin adds. You host it yourself, on your own machine, and nothing is shared publicly.

## The problem it solves

Looking for a job across five boards means opening each one every day, scrolling past offers you already rejected, seeing the same vacancy three times under slightly different titles, and losing track of where you applied. Sift does the checking and the bookkeeping, so you only read what is new and relevant.

## How it works

1. **Collect.** On a schedule, Sift reads public pages of the boards you switched on, within the hours and request rate you set.
2. **Normalise.** Titles, employers, locations, work modes, office days, seniority, contract types, technologies and salaries are put into one common shape.
3. **Merge.** The same vacancy posted on several boards becomes one entry, and a company is recognised with or without its legal form ("Acme" and "Acme Sp. z o.o."). Uncertain cases wait for a person to decide, and a merge can be split again.
4. **Match.** Each vacancy is scored against your presets (your saved searches). The rules are fixed and explained, not guessed by AI.
5. **Act.** You work through a ranked feed, get Discord alerts for good matches, and track applications.
6. **Learn.** The collected history becomes market analytics: demand, salaries, technologies, trends.

### Supported boards

Just Join IT, No Fluff Jobs, Bulldogjob, the:protocol and Pracuj.pl. All of them are **off until you switch them on**.

## How a match is scored

Every vacancy gets a score from 0 to 100 per preset, with the reasons listed next to it. The same listing and the same preset always give the same score.

- **Must-haves** decide whether a vacancy is eligible at all: role or title, seniority, work mode, country, contract, language, employer allow and block lists, listing age and board.
- **Weights** decide how well an eligible vacancy fits: skills, salary, seniority and the rest, each with the weight you gave it.
- **Skills** count your required and preferred technologies the listing asks for. When a board says which skills are required, **stack fit** also rewards a listing whose required skills your preset covers, even the ones you did not rank.
- **Salary** can be left out of the score entirely. Hourly, daily and yearly amounts are compared as monthly ones only if the preset opts into **period conversion**; currency, tax basis and contract are never converted.
- **Office days** of a hybrid listing are often not stated. What to do about that (allow, penalise or reject) is a choice on the preset, not a guess.
- **Unknown values** (salary, seniority, work mode, contract, location, office days) follow a policy you choose per preset: allow, penalise or reject.
- **Eligibility and notification thresholds** set the lowest score that appears in the feed and the lowest one that triggers an alert.

Changing a preset or the matching rules never rewrites history: scores are recalculated as new evaluations, so earlier results stay explainable.

## What you can do with it

| Screen | What it is for |
| --- | --- |
| **Dashboard** | Your search at a glance. The admin also sees how the sources are doing |
| **Feed** | Ranked matches, sorted by best match or newest. Filter by technology, city, contract, employer, or what is new or changed, act on several at once, and export. On a wide screen the chosen vacancy opens beside the list, and the keyboard does the rest: **J**/**K** to move, **S** save, **L** shortlist, **A** applied, **X** dismiss, **Z** undo, **?** for all of them. Several postings of one job share a row, and expired ones are hidden. Rows show an **Applied** badge beside the score when you already applied. Dismissing a vacancy offers an **Undo**, and going back to the feed returns you to the same place |
| **A vacancy** | The full description, the required skills you have and lack, what else the company has posted, why it matched, your status, notes, tags and follow-up date. Once you apply, your own copy of the ad |
| **Applications** | Every application and its stage, including ones you made outside Sift. Shows how long each has been quiet, flags overdue follow-ups, and counts replies and interviews per CV |
| **CVs and answers** | The versions of your CV, with an optional PDF, so each application records which one you sent; and the answers every form asks for, ready to copy |
| **Presets** | What you are looking for: must-haves, weights and priorities. Start from a template, preview a change before saving, and restore earlier versions |
| **Analytics** | Market, salary, source-coverage, funnel and data-quality charts, with CSV and JSON export, and the skills worth learning: what the jobs in your feed require and your presets do not name |
| **Notifications** | Discord channels, and rules for what to send: at once, hourly or as a daily digest, with quiet hours. A **daily reminder** can be switched on for due follow-ups, saved jobs about to expire and ads taken down after you applied |
| **AI summaries** | Optional short summaries through Google Gemini. Off by default |
| **Blocked companies** | Hide an employer everywhere without stopping collection; unblocking brings everything back |
| **Account** | Your name, password and timezone, and after how many days Sift sets a follow-up when you apply |

Long lists share one pagination bar with a choice of rows per page.

Admin only:

| Screen | What it is for |
| --- | --- |
| **Listings** | Every collected posting, before merging |
| **Duplicates** | Confirm or reject possible copies of the same vacancy |
| **Sources health** | Switch boards on and off, see each run, run one now, or stop a board immediately |
| **Quarantine** | Postings that could not be read correctly |
| **Settings** | Search terms, run intervals, collection window, request limits, Gemini and Discord |
| **People** | Add members, reset their passwords, deactivate them |

## Accounts

- **Admin** runs the installation: sources, global settings, duplicates and accounts, and has their own search.
- **Member** has their own presets, feed, applications, notifications and blocked companies over the same collected vacancies. Accounts never see each other's notes or statuses.

There is no sign-up page. The admin creates accounts.

## What it does not do

- It never applies for you or contacts anyone.
- It does not log in to job boards, solve CAPTCHAs or work around blocking. A challenge or an HTTP 403 stops that source.
- AI does not decide what matches, what is a duplicate, or what a salary is.
- It is not a public service and does not republish listings.

## Run it

- **On a server:** [DEPLOYMENT.md](DEPLOYMENT.md). One command, Docker, reachable over Tailscale.
- **For development:** the steps below.

### Requirements

- **With `lerd`** (recommended): PHP 8.5, Node 26, PostgreSQL, Redis and nginx, as configured in `.lerd.yaml`.
- **Without `lerd`:** PHP 8.3 or newer (8.5 recommended) with the PostgreSQL and Redis extensions, Composer, Node 22+, PostgreSQL and Redis.

### Local setup

```bash
composer install
npm install --ignore-scripts
cp .env.example .env
lerd php artisan key:generate
lerd php artisan migrate --seed
npm run build
```

`.env.example` points at `lerd-postgres` (database `sift`) and `lerd-redis`; change `DB_*`, `REDIS_*` and `APP_URL` if yours differ. Without `lerd`, drop the `lerd` prefix.

Seeding creates the admin account, the sources (all off), the technology dictionary and some starter presets. Locally the sign-in is **`admin@example.com` / `password`**. Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `.env` to choose your own; outside local and testing, `ADMIN_PASSWORD` is required.

Collection, alerts and analytics need the workers, so keep these running (or start them as lerd project workers):

```bash
lerd php artisan horizon
```

```bash
lerd php artisan schedule:work
```

While working on the frontend, run `npm run dev` instead of `npm run build`.

## Your first search

1. Open **Sources health**, check a board's policy and limits, and switch it on. Hover any badge, or open "What these labels mean", to see what it says.
2. Open **Presets**, start from a template or make your own, and activate it.
3. Wait for a run, or press **Run now** on the board. Matches appear in the **Feed**.
4. Optional: add a Discord channel and a notification rule.

## Settings

Search terms per board, run intervals, the Gemini key and limits, and the Discord bot token and test mode are edited on **Settings**. A value saved there replaces the one from `.env` and applies from the next run, without restarting workers. Secrets are stored encrypted with `APP_KEY` and are never shown again.

Settings also controls how boards are asked:

- **Your timezone**: every time in the app is shown in it. The collection window's timezone moves with it while the two are the same.
- **Collection window**: the days, hours and timezone in which boards may be asked, or "Any time". Default Monday to Friday, 08:00–18:00 Europe/Warsaw. A board can have its own.
- **Requests per minute** (1–30, default 6) and **at the same time** (1–5, default 1), per board.
- **Days to keep fetched pages** (0–90, default 7), for debugging a board whose pages changed.

**Run now** works outside the collection window, once every 10 minutes per board. The rate limit, the kill switch and the circuit breaker still apply.

To move values from `.env` into the app, run this once, then delete the lines it names:

```bash
lerd php artisan settings:import-env
```

Database credentials, `APP_KEY` and the backup settings stay in `.env`: you need them to reach or restore the database itself.

## Discord notifications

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
3. In Sift, paste it into **Settings → Discord → Bot token** and save. Only the admin does this; everyone's DMs are sent by the same bot.
4. Add the bot to a server you are in: **OAuth2 → URL Generator**, tick the `bot` scope, open the generated address and pick the server. It needs no permissions and no privileged intents.
5. In that server's privacy settings, allow **Direct Messages** from server members, or Discord rejects the bot's message.
6. Copy your user ID: **User Settings → Advanced → Developer Mode** on, then right-click your name → **Copy User ID**.
7. In Sift, open **Notifications** → **Add Discord channel**, name it, choose **Discord Bot DM**, paste the ID and press **Create channel**.
8. The bot sends you a 6-character code. Enter it on the channel within 15 minutes, or ask for a new one.

### Check it and choose what to receive

- **Settings → Discord → Send test message** sends to each of your enabled, verified channels and says which failed and why.
- A channel alone sends no alerts. On **Notifications**, add a **notification rule**: which preset, the minimum score and when to deliver.
- The **daily reminder** has its own switch, channel and hour on the same page. It is off until you turn it on, and never includes your notes or next actions ([ADR-0015](documentation/adr/0015-daily-search-reminder.md)).
- Alerts are delivered by the workers, so `horizon` and `schedule:work` must be running.

To configure the same from `.env` instead, set `SIFT_FAKE_DISCORD=false` and `SIFT_DISCORD_BOT_TOKEN=`.

**Gemini is separate and optional.** Notifications work without it. For AI summaries, create an API key in [Google AI Studio](https://aistudio.google.com/apikey), save it on **Settings** and switch AI on under **AI summaries**. A listing is sent to Gemini only when its board's policy allows it; without a key, a vacancy shows the start of its description instead.

## Commands

```bash
# Accounts
lerd php artisan users:create friend@example.com --member

# Sources: apply updated policies, try a source without writing, poll it now
lerd php artisan sources:publish-policy --all
lerd php artisan sources:probe fake_source --limit=5
lerd php artisan sources:poll fake_source --now

# Taxonomy, duplicates and feed maintenance
lerd php artisan taxonomy:sync
lerd php artisan clusters:backfill
lerd php artisan dedup:scan --chunk=200
lerd php artisan dedup:status
lerd php artisan feed:rebuild
lerd php artisan feed:age            # also hourly: freshness points and expiry

# Presets: install the starter templates, or re-score after a matcher, ranking
# or conversion version changes (run feed:rebuild once the match queue drains)
lerd php artisan presets:install-templates
lerd php artisan presets:recalculate

# Analytics: queue what is due (also hourly), or recalculate history
lerd php artisan analytics:build
lerd php artisan analytics:rebuild 2026-12-01 2026-12-16

# AI summaries sweep (also every five minutes)
lerd php artisan summaries:dispatch

# One user's workflow history, and copies of the ads applied to (also daily)
lerd php artisan workflow:export <user-id>
lerd php artisan workflow:keep-ads

# Operations (see the runbooks)
lerd php artisan retention:purge
lerd php artisan sources:revoke <source> --reason="..."
lerd php artisan backup:create        # needs SIFT_BACKUP_KEY
lerd php artisan backup:verify
lerd php artisan ops:preflight
```

`fake_source` is a fixture-only source for local and testing use; it does not exist in production.

## Under the hood

- **Backend:** PHP 8.5, Laravel 13, Horizon, PostgreSQL, Redis
- **Frontend:** Inertia.js, React 19, TypeScript, Tailwind CSS v4, Vite 8
- **Architecture:** a modular monolith under `app/Modules/`, checked with PHPStan level 8 and Deptrac
- **Source policies:** every board has a versioned policy (`documentation/source-policies/`) that is checked before each request ([ADR-0011](documentation/adr/0011-admin-controlled-collection.md))

### Modules

| Module | Responsibility |
| --- | --- |
| `Sources` | Board definitions, policies, run schedule and the kill switch |
| `Ingestion` | Fetching pages, parsing them, quarantining what cannot be read |
| `Listings` | Normalised listing snapshots and their history |
| `Taxonomy` | The dictionaries of technologies, roles and seniority |
| `Deduplication` | Merging copies of a vacancy into one cluster |
| `Matching` | Presets, scoring, ranking and the feed |
| `Workflow` | Your statuses, notes, tags, follow-ups, applications, CVs, saved answers and kept ads |
| `Notifications` | Discord channels, rules, digests and delivery |
| `Summaries` | Optional AI summaries |
| `Analytics` | Market, salary and funnel aggregates |
| `Settings` | Settings that the admin edits in the app |
| `Operations` | Source health, listings, quarantine, backups and retention |

## Testing

Tests use the separate `sift_testing` database (see `phpunit.xml`) and block all real HTTP requests. **Never run `migrate:fresh` or `migrate:rollback` against a database whose data you want to keep.**

```bash
lerd php artisan test --compact
lerd php vendor/bin/pint --dirty --format agent
lerd php vendor/bin/phpstan analyse --memory-limit=1G
lerd php vendor/bin/deptrac analyse
npm run typecheck && npm run build
```

## Documentation

- [DEPLOYMENT.md](DEPLOYMENT.md): running it on a server
- [Product and architecture specifications](documentation/docs/)
- [Architecture decision records](documentation/adr/README.md)
- [Runbooks](documentation/runbooks.md)
- [Source policies](documentation/source-policies/README.md)
- [Delivery roadmap](documentation/docs/10-delivery-roadmap.md), [acceptance criteria](documentation/docs/12-acceptance-criteria.md) and [release report](documentation/release-report.md)
- [Development guide](documentation/docs/11-agent-development-guide.md)
