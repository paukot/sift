# MVP release report

Date: 2026-12-16. Required by [acceptance criteria, section 12](docs/12-acceptance-criteria.md).

**Release status: signed off on 2026-12-16.** Every acceptance item is verified except the four under [Deferred](#deferred-approved-by-the-owner), which the owner approved deferring. The Phase 8 exit gate is met.

## Sources

Enabled: `fake_source` only (policy version 2, `APPROVED`, fixture data, local and testing environments).

All five real boards are **disabled** until the owner switches them on. Each has a `RESTRICTED` metadata-only policy: no raw bodies, no descriptions, no third-party AI, 2 requests a minute, Monday to Friday 08:00-18:00 Europe/Warsaw, next review 2027-03-11.

| Source | Policy version | Notes |
|---|---|---|
| `bulldogjob` | 3 | Public skill list pages; no publication date. |
| `just_join_it` | 3 | Sitemap and public offer pages; its API is never used. |
| `no_fluff_jobs` | 3 | Public list pages; `/api/`, `/posting/` and job pages are never used; no publication date. |
| `pracuj_pl` | 4 | Keyword list pages only. |
| `the_protocol` | 3 | Sitemap and public offer pages. |

Access to all five rests on the owner's attestation of their terms, not on written permission from the boards. Other sites are unsupported because they have no adapter and no reviewed policy.

## Versions

PHP 8.5.13, Laravel 13.46.0, Horizon 5.52.0, Inertia (Laravel) 3.8.0, PostgreSQL 16.15 (client tools 18.7), Redis 7.4.11, React 19.3.1, TypeScript 7.0.2, Vite 8.4.2, Tailwind CSS 4.3.5, ECharts 6.1.0, Node 26.15.0. PHPUnit 12.5.48, Larastan 3.16.0, Deptrac 4.7.3, Pint 1.32.3.

## Migrations and backup

- All migrations are applied to the development database, including `retention_runs`.
- Backup rehearsal on 2026-12-16: the development database was dumped, encrypted, restored into a new database in 2 seconds, its main tables were counted, and the new database was dropped. The database is small (3 listings, 12 snapshots), so this shows the procedure works, not how long a large restore takes.
- **Scheduled backups are off** until `SIFT_BACKUP_KEY` is set. The key must be kept somewhere other than this machine, and `SIFT_BACKUP_PATH` should point to another disk.

## Validation

| Command | Result |
|---|---|
| `php artisan test --compact` | 1862 passed |
| `vendor/bin/phpstan analyse` (level 8) | no errors |
| `vendor/bin/deptrac analyse` | 0 violations |
| `vendor/bin/pint` | passed |
| `npm run typecheck` | passed |
| `composer audit` / `npm audit` | no advisories |

Measured at 100,000 listings: dashboards p95 about 0.1 s (budget 2 s), one day of analytics facts built in about 15 s, feed queries and preset preview within their budgets (500 ms, 10 s).

## Acceptance items

Test names are classes under `tests/`.

| Section | Result | Evidence |
|---|---|---|
| 1. Source access and ingestion (11) | verified | `SourceExitGateTest`, `PolicyEnforcingHttpClientTest`, `HttpAccessTest`, `PollSourceTest`, `SourceIsolationTest`, `RecordListingObservationTest`, `ApplyListingLifecycleTest`, `CommitListingTest`, `Phase8ExitGateTest` (forbidden fields are neither stored nor notified) |
| 2. Normalization and history (7) | verified | `ListingFacetNormalizerTest`, `ContentHasherTest`, `RecordListingObservationTest`, `PresetEvaluatorTest` (salary contexts) |
| 3. Presets, matching, ranking (10) | verified | `Phase3ExitGateTest`, `PresetEvaluatorTest`, `PresetVersioningTest`, `PreviewPresetTest`, `PresetTemplatesTest`, `FeedQueryTest`, `Phase6ExitGateTest` |
| 4. Deduplication (8) | verified | `PairSimilarityTest`, `ClusterMergeAndSplitTest`, `ClusterActivityTest`, `Phase4ExitGateTest`, `DashboardFiguresTest` |
| 5. Personal workflow (6) | verified | `JobWorkflowTest`, `WorkflowPagesTest`, `ExportTest`. The feed export is the owner's own list and includes each vacancy's status; notes and tags are only in `workflow:export`. |
| 6. Discord (8) | verified against fakes and HTTP contracts | `Phase5ExitGateTest`, `NotificationPipelineTest`, `DiscordTransportsTest`, `LogRedactionTest`. No message has been sent to a live Discord server. |
| 7. Gemini (9) | verified | `SummaryPipelineTest`, `GeminiSummaryProviderTest`, `SummaryOutputValidatorTest`, `PersonalDataRedactorTest`, `SummaryPagesTest`, `Phase6ExitGateTest` |
| 8. Analytics (8) | verified | `Phase7ExitGateTest`, `DashboardFiguresTest`, `AnalyticsDomainTest` |
| 9. Security and privacy | 6 verified, 2 deferred | `UrlGuardTest`, `AuthenticationTest`, `SecurityHeadersTest`, `TrustedProxyAndSessionTest`, `LogRedactionTest`, queue payload tests in `PollSourceTest` |
| 10. Retention and operations (9) | verified | `RetentionTest`, `RawArtifactStoreTest`, `BackupTest`, `CircuitBreakerGateTest`, `Phase8ExitGateTest`, the rehearsal above |
| 11. Performance (5) | 3 verified, 2 deferred | `FeedQueryPerformanceTest`, `DashboardPerformanceTest`, `PreviewPresetPerformanceTest` |

No item is failed.

## Deferred (approved by the owner)

Approved on 2026-12-16. None of these is verified: each stays open until the work in the last column is done, and the first two must be done before a network deployment or a second account.

| Item | Why | What would verify it |
|---|---|---|
| 9: a network-accessible deployment requires HTTPS | No deployment was made. `ops:preflight` refuses a non-HTTPS URL or insecure cookie, and HSTS is sent over HTTPS. | The owner runs [runbook 12](runbooks.md#12-reach-sift-over-tailscale-and-let-a-friend-in) and checks the certificate and preflight. |
| 9: cross-user isolation before multi-user release | **Verified** after release (ADR-0012): `CrossUserIsolationTest` covers every route, `AccountsTest` the account lifecycle. | Done. |
| 11: a new listing reaches the feed within 10 minutes of its poll | Not measured; needs a live source. Detail-fetch boards at 2 requests a minute take longer than 10 minutes for more than about 20 new offers in one run. | Enable a board and compare poll and feed times. |
| 11: an alert is enqueued within one minute of the match | Event driven on the queue, but not timed. | Time it on a live run. |

## Also not done

These are Phase 8 work items rather than acceptance items.

- `composer deploy` and the rollback steps have not been rehearsed.
- Accessibility: an automated audit of the pages (names, headings, tables, contrast, 320 px width) was clean; no screen reader or full keyboard pass was made.

## Blind spots

- Every adapter is tested against saved fixtures. A live board may differ on the first day.
- Three boards give list pages only: no description, so matching uses titles, tags and salary text; two give no publication date.
- Tax basis is often inferred or missing, and salaries in different contexts are never compared, so many cannot be checked against a floor.
- The adapter version also stands for the parser version.
- Cross-source merging is conservative: duplicates may stay separate.
- Contact details are removed before AI submission; personal names in prose may not be.
- Retention redacts old snapshots; titles and structured facts are kept.
- Backup and retention results are in the log and `retention_runs`, not on an operations page.

## Budgets

- AI (per day): 50 requests, 200,000 input tokens, 0.50 USD (the cost limit needs token prices to be set). Off by default per user, and no real source permits it.
- Notifications: at most one alert per cluster, channel and trigger; quiet hours, material-change cooldown, hourly and daily digests per rule.

## Rollback

`composer deploy` takes a backup before changing anything. To roll back, follow [runbook 11](runbooks.md#11-a-deployment-or-migration-went-wrong), and [runbook 10](runbooks.md#10-restore-postgresql) if data must be restored.
