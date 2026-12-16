# Runbooks

What to do when something goes wrong. Commands are run from the project root; with lerd, prefix `php` and `composer` with `lerd`.

Two switches stop the outside world without losing anything:

- Stop one source: switch it off on **Operations → Sources**. No further request leaves for it.
- Stop all processing: `php artisan horizon:pause` (resume with `php artisan horizon:continue`). Also stop the scheduler if nothing new may be queued.

## 1. A source blocks us or changes its terms

Signs: a run ends `blocked`, the circuit is open, a CAPTCHA or login page, a new clause in the terms or `robots.txt`.

1. Switch the source off.
2. Do not work around it. No other headers, proxies or CAPTCHA solving.
3. Read the current terms and `robots.txt` yourself.
4. If access is no longer permitted, revoke it (runbook 8). This deletes its stored text and retires its listings.
5. If it is still permitted, update the policy in `BoardPolicyCatalog` and `documentation/source-policies/`, then `php artisan sources:publish-policy <source>`. Reset the circuit on the source page and enable the source.
6. If the block followed a faster rate or a wider window, lower **Requests per minute** or narrow the board's collection window on **Settings** before enabling it again. Each change is published as a new policy version.

## 2. Parser regression

Signs: quarantined records, `parse_changed` errors, a circuit opened by parse failures, a sudden empty discovery.

Nothing is removed by this: only complete successful runs count against a listing.

1. Switch the source off.
2. `php artisan sources:probe <source> --limit=3 --dump-dir=/tmp/probe` needs the source enabled and its window open; it stores no listings. Delete the dump afterwards, it may hold third-party text.
3. Add a sanitized fixture that reproduces the change under `tests/Fixtures/Sources/`, fix the parser, bump the adapter version, run its tests.
4. Deploy, reset the circuit, enable the source, and check one run.
5. Discard the quarantine records that are resolved on **Operations → Quarantine**.

## 3. Listings were marked removed that are still online

Cause: a source answered "successfully" with a partial list on several runs.

1. Switch the source off so the count does not continue.
2. Find the cause on the source page (run history and seen counts).
3. Fix it, enable the source and let one run finish. A listing that is seen again becomes active by itself and records a reactivation.
4. Notes, statuses and tags are unaffected. Rebuild the affected analytics days: `php artisan analytics:rebuild <from> <to>`.

## 4. Queue backlog or stuck runs

1. Open Horizon (`/horizon`): which queue is waiting, and are its workers running?
2. Restart workers: `php artisan horizon:terminate` (the service manager starts them again).
3. Failed jobs: `php artisan queue:failed`, then `php artisan queue:retry <id>`.
4. After Redis lost its data nothing durable is gone. Re-queue the work: `php artisan ingestion:dispatch-pending-fetches`, `php artisan ingestion:finalize-stuck-runs`, `php artisan notifications:dispatch`, `php artisan summaries:dispatch`. The scheduler does all of this on its own within ten minutes.

## 5. Duplicate or missing notification

A message is sent at most once per idempotency key. A send that was interrupted is marked failed with `delivery_interrupted` and is **not** repeated, because it may have arrived.

1. Open **Notifications** and find the delivery and its attempts.
2. For `delivery_interrupted`, look in Discord first. Use **Retry** only if the message is not there.
3. A real duplicate means two outbox rows with different keys: note both keys, disable the rule, and check whether the vacancy was split into two clusters (merge them on **Duplicates**).
4. No alert at all for a vacancy: check whether its company is under **Settings → Blocked companies**. Blocking stops new alerts only; a message already queued (quiet hours, rate limit) is still delivered.

## 6. A secret leaked

| Secret | Action |
|---|---|
| Discord webhook | Delete it in Discord, create a new one, update the channel on **Notifications**. |
| Discord bot token | Reset it in the Discord developer portal, then save the new one on **Settings**. |
| Gemini API key | Revoke it in Google AI Studio, create a new one, then save it on **Settings**. |
| Admin password | Set `ADMIN_PASSWORD`, run `php artisan db:seed --class=AdminSeeder`, then delete the rows of the `sessions` table. |
| `APP_KEY` | Put the old value in `APP_PREVIOUS_KEYS`, set a new `APP_KEY`, then save each webhook channel and each secret on **Settings** again. |
| `SIFT_BACKUP_KEY` | Set a new key, run `php artisan backup:create`, then delete the backups made with the old key. |

Then look in `storage/logs` for use of the leaked value. Never commit a secret; if one reached git, rotating it is the fix, not rewriting history.

## 7. Gemini quota or cost spike

1. Switch AI off on **Summaries**. The feed, matching and alerts do not depend on it.
2. Check the day's requests and tokens on the same page.
3. Lower `SIFT_AI_REQUESTS_PER_DAY`, `SIFT_AI_INPUT_TOKENS_PER_DAY` or `SIFT_AI_COST_MICRO_USD_PER_DAY`. The cost limit works only when the token prices are set.

## 8. Delete a source's content (request, revoked permission)

```bash
php artisan sources:revoke <source> --reason="why, and who asked"
```

This cannot be undone. It revokes the policy and disables the source, deletes raw bodies, description text, technology evidence, quarantined records and AI summaries, stops unsent messages, and retires the listings. Your notes and statuses stay, with titles and links.

Backups still hold the content until they expire (30 days). Delete them by hand if it must go sooner, after making a new one.

## 9. Two different jobs were merged

1. Open the cluster and split the listing that does not belong. History and workflow are kept.
2. On **Duplicates**, mark the pair **Different** if it is offered again; it will not be merged automatically.
3. If many merges are wrong, raise `SIFT_DEDUP_AUTO_THRESHOLD`, restart workers, and split the rest.
4. `php artisan analytics:rebuild <from> <to>` for the affected days.

## 10. Restore PostgreSQL

Check a backup without touching anything:

```bash
php artisan backup:verify
```

It restores the newest backup into a new database, counts the main tables and drops it again. A file name can be given to check an older one.

Real recovery:

1. `php artisan down`, stop Horizon and the scheduler.
2. `php artisan backup:verify <file> --keep` and note the database name it prints.
3. Set `DB_DATABASE` in `.env` to that name, `php artisan migrate --force`, `php artisan optimize`.
4. **Before starting the scheduler**, stop old alerts from going out again. What was pending when the backup was made may have been sent since:

   ```sql
   UPDATE notification_outbox SET status = 'PERMANENT_FAILURE'
   WHERE status IN ('PENDING', 'DEFERRED_QUIET_HOURS', 'RETRYABLE_FAILURE', 'SENDING');
   ```

   Also disable the notification rules until each source has been polled once: vacancies found between the backup and now would otherwise alert a second time.
5. Repeat what the backup predates: `php artisan sources:revoke` for any source revoked since, then `php artisan retention:purge`.
6. Start Horizon and the scheduler, `php artisan up`.

The old database is left as it was. Drop it only when the restored one is confirmed.

`backup:verify` uses `psql` rather than `pg_restore` for the load, because a newer `pg_dump` writes `SET transaction_timeout`, which PostgreSQL 16 rejects. Restoring by hand with `pg_restore` 17 or newer into 16 shows that one error; it is harmless.

## 11. A deployment or migration went wrong

For a Docker deployment, see "Going back to an earlier version" in [DEPLOYMENT.md](../DEPLOYMENT.md). The steps below are for `composer deploy`.

`composer deploy` makes a backup first and stops at the first failing step, leaving the site in maintenance mode.

1. Read the failing step's output.
2. Code only (no migration ran): check out the previous commit, `composer install --no-dev`, `npm ci`, `npm run build`, `php artisan optimize`, `php artisan horizon:terminate`, `php artisan up`.
3. A migration ran and failed or damaged data: check out the previous commit, then restore the pre-deploy backup (runbook 10). Prefer that over `migrate:rollback`, which drops columns and their data.

## 12. Reach Sift over Tailscale and let a friend in

For a Docker deployment, steps a to c are covered by [DEPLOYMENT.md](../DEPLOYMENT.md); continue here from step d.

Run these yourself; this section was written from the lerd and Tailscale documentation and has not been executed. The only traffic meant to reach Sift is HTTPS from your tailnet. **Never use `tailscale funnel`** or forward a port on your router.

### a. Environment

In `.env` of the site that will be served:

```
APP_ENV=production
APP_URL=https://<machine>.<tailnet>.ts.net
TRUSTED_PROXIES=127.0.0.1,::1
SESSION_SECURE_COOKIE=true
```

Then `php artisan config:clear` and `php artisan ops:preflight`. It refuses a non-HTTPS URL and insecure cookies.

### b. A local port that answers as Sift

lerd's web server routes by host name and answers 404 to the `ts.net` name, so Tailscale needs a port that always reaches this site. `lerd lan:share` (run in the project) provides one and prints it.

That port listens on **every network interface**, not only on Tailscale: people on the same Wi-Fi can reach it over plain HTTP. Block it in your firewall for every interface except loopback. `lerd lan:unshare` removes it.

Check it before going on; expect `200`:

```bash
curl -s -o /dev/null -w '%{http_code}\n' -H 'X-Forwarded-Proto: https' -H 'X-Forwarded-Host: <machine>.<tailnet>.ts.net' http://127.0.0.1:<port>/login
```

### c. Serve it over HTTPS

```bash
tailscale serve --bg --https=443 http://127.0.0.1:<port>
```

`tailscale serve status` shows what is served (`tailscale serve --help` if your version differs). Open `https://<machine>.<tailnet>.ts.net`, sign in, and check that links stay on that name and that the styles load. Links that point at a LAN address come from the rewriting `lan:share` does; stop and fix that before inviting anyone.

### d. Let the friend reach only that port

1. In the Tailscale admin console, open **Machines**, then **Share** on this machine, and send the friend the invite. They need their own Tailscale account.
2. In **Access controls**, give people you shared with port 443 only:

```json
"grants": [
  { "src": ["autogroup:member"], "dst": ["*"], "ip": ["*"] },
  { "src": ["autogroup:shared"], "dst": ["*"], "ip": ["tcp:443"] }
]
```

A rule whose `src` is `*` also covers shared users: remove or narrow it, including the default allow-all rule, or the second line restricts nothing.

### e. Their account

On **Settings → People** add them and send the one-time password over a channel you trust, or run `php artisan users:create <email> --name="<name>" --member`. They change it on **Account**. To take access away: **Deactivate** on the same page, and remove the share in the admin console.

### f. Afterwards

Ask the friend to open the address. Then update the two HTTPS and isolation rows under Deferred in `documentation/release-report.md`.
