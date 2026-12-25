<?php

/**
 * A collection window read from the environment under one prefix: whether it
 * is ignored ("any time"), its ISO weekdays, local start and end, and timezone.
 * Saved settings replace these values (docs/02, section 5; ADR 0011).
 *
 * @return array{own?: bool, any_time: bool, days: list<int>, start: string, end: string, timezone: string}
 */
$collectionWindow = static function (string $prefix, bool $withOwnToggle = false): array {
    $window = [
        'any_time' => (bool) env($prefix.'_ANY_TIME', false),
        'days' => array_values(array_map(
            intval(...),
            array_filter(explode(',', (string) env($prefix.'_DAYS', '1,2,3,4,5')), static fn (string $day): bool => trim($day) !== ''),
        )),
        'start' => (string) env($prefix.'_START', '08:00'),
        'end' => (string) env($prefix.'_END', '18:00'),
        'timezone' => (string) env($prefix.'_TIMEZONE', 'Europe/Warsaw'),
    ];

    return $withOwnToggle ? ['own' => (bool) env($prefix.'_OWN', false), ...$window] : $window;
};

return [

    /*
    |--------------------------------------------------------------------------
    | Default tenant and admin
    |--------------------------------------------------------------------------
    |
    | Sift runs as a single-admin application (docs/05, section 3). The admin
    | seeder creates one tenant and one admin account from these values. The
    | password has no default: it must be set with ADMIN_PASSWORD, except in the
    | local and testing environments where the seeder falls back to the
    | documented development password.
    |
    */

    'tenant' => [
        'name' => env('TENANT_NAME', 'Default'),
    ],

    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'email' => env('ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('ADMIN_PASSWORD'),
        'locale' => env('ADMIN_LOCALE', 'en'),
        'timezone' => env('ADMIN_TIMEZONE', 'UTC'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login throttling
    |--------------------------------------------------------------------------
    |
    | Failed and successful login attempts are counted per email address and IP
    | address. Once the maximum is reached the visitor must wait out the decay.
    |
    */

    'login' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('LOGIN_DECAY_SECONDS', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Polling schedule
    |--------------------------------------------------------------------------
    |
    | The scheduler runs `sources:schedule` every minute; a source is polled
    | when its last run plus its interval plus a deterministic jitter has
    | passed (docs/04, section 4.1). The jitter is derived from the source code
    | and capped at half the interval. `intervals` overrides the default per
    | source code, in minutes; the fake source polls every minute locally.
    |
    */

    'schedule' => [
        'default_interval_minutes' => (int) env('SIFT_POLL_INTERVAL_MINUTES', 15),
        'jitter_seconds' => (int) env('SIFT_POLL_JITTER_SECONDS', 60),
        // The pause between two "Run now" clicks for one source. Such a run ignores the polling window.
        'manual_cooldown_seconds' => (int) env('SIFT_MANUAL_RUN_COOLDOWN_SECONDS', 600),
        'intervals' => [
            'fake_source' => (int) env('SIFT_FAKE_SOURCE_INTERVAL_MINUTES', 1),
            'just_join_it' => (int) env('SIFT_JUST_JOIN_IT_INTERVAL_MINUTES', 240),
            'the_protocol' => (int) env('SIFT_THE_PROTOCOL_INTERVAL_MINUTES', 240),
            'no_fluff_jobs' => (int) env('SIFT_NO_FLUFF_JOBS_INTERVAL_MINUTES', 120),
            'bulldogjob' => (int) env('SIFT_BULLDOGJOB_INTERVAL_MINUTES', 120),
            'pracuj_pl' => (int) env('SIFT_PRACUJ_PL_INTERVAL_MINUTES', 120),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit breaker
    |--------------------------------------------------------------------------
    |
    | Pauses a source after access blocks, systemic parse failures, failed
    | runs or repeated empty discoveries. A pause never needs a manual reset:
    | when its cooldown ends one probe run is sent, and a probe that fails
    | doubles the cooldown up to `max_cooldown_seconds`. A failed run pauses
    | for `initial_cooldown_seconds`, an access block (401, 403, a challenge
    | page) for `access_blocked_initial_cooldown_seconds`. A detail page that
    | is blocked pauses the source only after `access_blocked_fetch_threshold`
    | blocked responses in a row. An alert is sent once per incident, when
    | `alert_after_consecutive_failures` failures followed each other (an
    | access block alerts at once), and once more when the source recovers.
    |
    */

    'circuit_breaker' => [
        'parse_failure_ratio_threshold' => (float) env('SIFT_BREAKER_PARSE_FAILURE_RATIO', 0.5),
        'parse_failure_min_sample' => (int) env('SIFT_BREAKER_PARSE_FAILURE_MIN_SAMPLE', 5),
        'consecutive_parse_failure_runs' => (int) env('SIFT_BREAKER_CONSECUTIVE_PARSE_RUNS', 3),
        'consecutive_failed_runs' => (int) env('SIFT_BREAKER_CONSECUTIVE_FAILED_RUNS', 1),
        'consecutive_empty_discovery_runs' => (int) env('SIFT_BREAKER_CONSECUTIVE_EMPTY_RUNS', 2),
        'initial_cooldown_seconds' => (int) env('SIFT_BREAKER_INITIAL_COOLDOWN_SECONDS', 900),
        'max_cooldown_seconds' => (int) env('SIFT_BREAKER_MAX_COOLDOWN_SECONDS', 86400),
        'access_blocked_initial_cooldown_seconds' => (int) env('SIFT_BREAKER_ACCESS_BLOCKED_COOLDOWN_SECONDS', 3600),
        'access_blocked_fetch_threshold' => (int) env('SIFT_BREAKER_ACCESS_BLOCKED_FETCH_THRESHOLD', 3),
        'alert_after_consecutive_failures' => (int) env('SIFT_BREAKER_ALERT_AFTER_FAILURES', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ingestion run limits
    |--------------------------------------------------------------------------
    |
    | Hard bounds of one run, applied on top of what an adapter declares.
    |
    */

    'ingestion' => [
        'max_discovery_pages' => (int) env('SIFT_MAX_DISCOVERY_PAGES', 5),
        'max_discovery_pages_ceiling' => (int) env('SIFT_MAX_DISCOVERY_PAGES_CEILING', 50),
        'max_listings_per_run' => (int) env('SIFT_MAX_LISTINGS_PER_RUN', 100),

        /*
        | Detail fetches (docs/04, section 4.3). `max_attempts` is how many
        | RETRYABLE failures one task may have; a closed window or a rate limit
        | never counts. `run_idle_timeout_hours` is how long a run may wait for
        | its tasks without any activity before the safety job gives up on the
        | rest: it must outlast a weekend with a closed polling window.
        | `worker_lost_minutes` is how long a task may stay `running` before it
        | is considered abandoned by a crashed worker. `redispatch_minutes` is
        | how long a pending task may go without a queued job before the
        | pending-fetches command queues it again. `min_relevance_for_new` (0-100)
        | stops fetching NEW offers whose discovery relevance to the active
        | presets is below it; 0 (the default) fetches every new offer.
        */
        'fetch' => [
            'max_attempts' => (int) env('SIFT_FETCH_MAX_ATTEMPTS', 3),
            'run_idle_timeout_hours' => (int) env('SIFT_FETCH_RUN_IDLE_TIMEOUT_HOURS', 72),
            'worker_lost_minutes' => (int) env('SIFT_FETCH_WORKER_LOST_MINUTES', 15),
            'redispatch_minutes' => (int) env('SIFT_FETCH_REDISPATCH_MINUTES', 15),
            'redispatch_batch' => (int) env('SIFT_FETCH_REDISPATCH_BATCH', 50),
            'min_relevance_for_new' => (int) env('SIFT_FETCH_MIN_RELEVANCE_FOR_NEW', 0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-source adapter settings
    |--------------------------------------------------------------------------
    |
    | Board specifics stay here, never in the pipeline. Keyed by source code;
    | every key is optional and falls back to what the adapter declares:
    |
    | - `max_fetches_per_run`: detail pages one run may activate (overrides the
    |   adapter's capability; 0 activates nothing, the backlog just grows).
    |   Jobs are spaced 60 / rate seconds apart, so 120 pages at the usual
    |   policy rate of 6 a minute take 20 minutes of a run that recurs every
    |   2-4 hours; the policy gate's rate stays the authority;
    | - `recheck_after_days`: age of the last detail fetch after which a tracked
    |   listing is fetched again (default: the adapter's capability, 7);
    | - `max_discovery_pages`: page budget of one run, never above
    |   `ingestion.max_discovery_pages_ceiling`;
    | - `scope`, `lists`: adapter specific discovery settings, read by the
    |   adapter itself.
    |
    | Lifecycle thresholds of a source live under `lifecycle.sources`.
    |
    | Example:
    |   'just_join_it' => [
    |       'max_fetches_per_run' => (int) env('SIFT_JUSTJOINIT_MAX_FETCHES', 120),
    |       'recheck_after_days' => 7,
    |   ],
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Collection window, rate and raw-body retention
    |--------------------------------------------------------------------------
    |
    | When the boards may be contacted, set by the admin (ADR 0011). `window`
    | applies to every board unless the board has its own window turned on
    | under `sources.<code>.window`. `any_time` drops the window altogether.
    | `raw_body_retention_days` keeps fetched pages for debugging parsers; 0
    | keeps none. A change publishes new policy versions of the boards.
    |
    */

    'collection' => [
        'window' => $collectionWindow('SIFT_COLLECTION_WINDOW'),
        'raw_body_retention_days' => (int) env('SIFT_RAW_BODY_RETENTION_DAYS', 7),
    ],

    'sources' => [
        'just_join_it' => [
            'categories' => array_values(array_filter(array_map(
                static fn (string $category): string => strtolower(trim($category)),
                explode(',', (string) env('SIFT_JUST_JOIN_IT_CATEGORIES', 'php,javascript,testing')),
            ), static fn (string $category): bool => $category !== '')),
            'max_fetches_per_run' => (int) env('SIFT_JUST_JOIN_IT_MAX_FETCHES', 120),
            'recheck_after_days' => (int) env('SIFT_JUST_JOIN_IT_RECHECK_DAYS', 3),
            'max_parts_per_run' => (int) env('SIFT_JUST_JOIN_IT_MAX_PARTS', 10),
            'requests_per_minute' => (int) env('SIFT_JUST_JOIN_IT_REQUESTS_PER_MINUTE', 6),
            'max_concurrency' => (int) env('SIFT_JUST_JOIN_IT_MAX_CONCURRENCY', 1),
            'window' => $collectionWindow('SIFT_JUST_JOIN_IT_WINDOW', withOwnToggle: true),
        ],
        'no_fluff_jobs' => [
            'lists' => array_values(array_filter(array_map(
                static fn (string $slug): string => strtolower(trim($slug)),
                explode(',', (string) env('SIFT_NO_FLUFF_JOBS_LISTS', 'php,laravel,typescript,playwright,testing')),
            ), static fn (string $slug): bool => $slug !== '')),
            'pages_per_list' => (int) env('SIFT_NO_FLUFF_JOBS_PAGES_PER_LIST', 3),
            'max_fetches_per_run' => (int) env('SIFT_NO_FLUFF_JOBS_MAX_FETCHES', 120),
            'recheck_after_days' => (int) env('SIFT_NO_FLUFF_JOBS_RECHECK_DAYS', 3),
            'requests_per_minute' => (int) env('SIFT_NO_FLUFF_JOBS_REQUESTS_PER_MINUTE', 6),
            'max_concurrency' => (int) env('SIFT_NO_FLUFF_JOBS_MAX_CONCURRENCY', 1),
            'window' => $collectionWindow('SIFT_NO_FLUFF_JOBS_WINDOW', withOwnToggle: true),
        ],
        'bulldogjob' => [
            'lists' => array_values(array_filter(array_map(
                static fn (string $skill): string => trim($skill),
                explode(',', (string) env('SIFT_BULLDOGJOB_LISTS', 'PHP,Laravel,TypeScript,Playwright')),
            ), static fn (string $skill): bool => $skill !== '')),
            'max_fetches_per_run' => (int) env('SIFT_BULLDOGJOB_MAX_FETCHES', 120),
            'recheck_after_days' => (int) env('SIFT_BULLDOGJOB_RECHECK_DAYS', 3),
            'requests_per_minute' => (int) env('SIFT_BULLDOGJOB_REQUESTS_PER_MINUTE', 6),
            'max_concurrency' => (int) env('SIFT_BULLDOGJOB_MAX_CONCURRENCY', 1),
            'window' => $collectionWindow('SIFT_BULLDOGJOB_WINDOW', withOwnToggle: true),
        ],
        'the_protocol' => [
            'slug_keywords' => array_values(array_filter(array_map(
                static fn (string $keyword): string => strtolower(trim($keyword)),
                explode(',', (string) env('SIFT_THE_PROTOCOL_SLUG_KEYWORDS', 'php,laravel,symfony,typescript,javascript,playwright,qa,test,tester')),
            ), static fn (string $keyword): bool => $keyword !== '')),
            'max_fetches_per_run' => (int) env('SIFT_THE_PROTOCOL_MAX_FETCHES', 120),
            'recheck_after_days' => (int) env('SIFT_THE_PROTOCOL_RECHECK_DAYS', 3),
            'max_parts_per_run' => (int) env('SIFT_THE_PROTOCOL_MAX_PARTS', 10),
            'requests_per_minute' => (int) env('SIFT_THE_PROTOCOL_REQUESTS_PER_MINUTE', 6),
            'max_concurrency' => (int) env('SIFT_THE_PROTOCOL_MAX_CONCURRENCY', 1),
            'window' => $collectionWindow('SIFT_THE_PROTOCOL_WINDOW', withOwnToggle: true),
        ],
        'pracuj_pl' => [
            'keywords' => array_values(array_filter(array_map(
                static fn (string $keyword): string => strtolower(trim($keyword)),
                explode(',', (string) env('SIFT_PRACUJ_PL_KEYWORDS', 'php,laravel,typescript,playwright,javascript')),
            ), static fn (string $keyword): bool => $keyword !== '')),
            'pages_per_keyword' => (int) env('SIFT_PRACUJ_PL_PAGES_PER_KEYWORD', 2),
            'max_fetches_per_run' => (int) env('SIFT_PRACUJ_PL_MAX_FETCHES', 120),
            'recheck_after_days' => (int) env('SIFT_PRACUJ_PL_RECHECK_DAYS', 3),
            'requests_per_minute' => (int) env('SIFT_PRACUJ_PL_REQUESTS_PER_MINUTE', 6),
            'max_concurrency' => (int) env('SIFT_PRACUJ_PL_MAX_CONCURRENCY', 1),
            'window' => $collectionWindow('SIFT_PRACUJ_PL_WINDOW', withOwnToggle: true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Listing lifecycle
    |--------------------------------------------------------------------------
    |
    | How many successive SUCCESSFUL, COMPLETE runs must omit a listing before
    | it becomes stale and before it becomes removed (docs/04, section 4.5).
    | Failed, blocked, partial or truncated runs never count. `sources` holds
    | optional per-source overrides keyed by source code, for example
    | `'just_join_it' => ['stale_after' => 3, 'removed_after' => 8]`; either
    | number may be omitted. removed_after must be greater than stale_after.
    |
    */

    'lifecycle' => [
        'stale_after' => (int) env('SIFT_LIFECYCLE_STALE_AFTER', 2),
        'removed_after' => (int) env('SIFT_LIFECYCLE_REMOVED_AFTER', 4),
        'sources' => [
            'no_fluff_jobs' => [
                'stale_after' => (int) env('SIFT_NO_FLUFF_JOBS_STALE_AFTER', 3),
                'removed_after' => (int) env('SIFT_NO_FLUFF_JOBS_REMOVED_AFTER', 6),
            ],
            'bulldogjob' => [
                'stale_after' => (int) env('SIFT_BULLDOGJOB_STALE_AFTER', 3),
                'removed_after' => (int) env('SIFT_BULLDOGJOB_REMOVED_AFTER', 6),
            ],
            'pracuj_pl' => [
                'stale_after' => (int) env('SIFT_PRACUJ_PL_STALE_AFTER', 3),
                'removed_after' => (int) env('SIFT_PRACUJ_PL_REMOVED_AFTER', 6),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | `backup:create` writes encrypted dumps to `path`; point it at a folder
    | that leaves the machine (a synced or mounted one). `key` is 32 random
    | bytes, base64 encoded. Keep a copy of it somewhere else: without it the
    | backups cannot be read.
    |
    */

    'backup' => [
        'path' => env('SIFT_BACKUP_PATH', dirname(__DIR__).'/storage/app/private/backups'),
        'key' => env('SIFT_BACKUP_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Defaults of docs/09, section 6, in days. A source policy may be stricter
    | about its normalized history, never looser: the shorter of the two wins.
    | `retention:purge` applies these daily. `interrupted_delivery_minutes` is
    | how long a notification may stay mid-send before its worker is presumed
    | dead; it is then marked failed for the admin to decide, never resent.
    |
    */

    'retention' => [
        'normalized_days' => (int) env('SIFT_RETENTION_NORMALIZED_DAYS', 730),
        'diagnostics_days' => (int) env('SIFT_RETENTION_DIAGNOSTICS_DAYS', 90),
        'notification_payload_days' => (int) env('SIFT_RETENTION_PAYLOAD_DAYS', 90),
        'delivery_metadata_days' => (int) env('SIFT_RETENTION_DELIVERY_DAYS', 365),
        'backup_days' => (int) env('SIFT_RETENTION_BACKUP_DAYS', 30),
        'interrupted_delivery_minutes' => (int) env('SIFT_INTERRUPTED_DELIVERY_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deduplication
    |--------------------------------------------------------------------------
    |
    | `source_priority` ranks sources when a vacancy appears on several of them
    | and every other representative rule ties (docs/06, section 8). It maps a
    | source code to a number, lower first; a source that is not listed ranks
    | after every listed one. Changing it takes effect the next time a cluster
    | is refreshed.
    |
    */

    'deduplication' => [
        'source_priority' => [],
        'block_cap' => (int) env('SIFT_DEDUP_BLOCK_CAP', 50),
        'publication_window_days' => (int) env('SIFT_DEDUP_PUBLICATION_WINDOW_DAYS', 14),
        'salary_band_width_minor' => (int) env('SIFT_DEDUP_SALARY_BAND_WIDTH_MINOR', 200_000),
        'similarity_auto_threshold' => (int) env('SIFT_DEDUP_AUTO_THRESHOLD', 90),
        'similarity_review_threshold' => (int) env('SIFT_DEDUP_REVIEW_THRESHOLD', 75),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fake external services
    |--------------------------------------------------------------------------
    |
    | Local development and tests use fake Gemini and Discord adapters (docs/09,
    | section 10): no credentials, no network. Discord's defaults to on in the
    | local and testing environments, Gemini's only in testing, so that without a
    | key the summary of a vacancy is the start of its description instead of
    | invented text. With a fake off and no credentials for the real service,
    | requesting it throws a clear exception.
    |
    */

    'fakes' => [
        'gemini' => (bool) env('SIFT_FAKE_GEMINI', env('APP_ENV') === 'testing'),
        'discord' => (bool) env('SIFT_FAKE_DISCORD', in_array(env('APP_ENV'), ['local', 'testing'], true)),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI summaries
    |--------------------------------------------------------------------------
    |
    | Gemini enrichment when `sift.fakes.gemini` is off (docs/07, sections 1 to
    | 5). Nothing is sent unless the user switches AI on and the listing's
    | source policy permits third-party AI. Check model names, quotas and prices
    | on Google's pricing and rate-limit pages; do not rely on these defaults.
    | Money is integer micro-US-dollars (1 USD = 1,000,000). While a price is 0
    | the cost limit cannot trigger and only the request and token limits apply.
    |
    */

    'ai' => [
        'model' => env('SIFT_GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'api_key' => env('SIFT_GEMINI_API_KEY'),
        'api_base' => env('SIFT_GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout_seconds' => (int) env('SIFT_GEMINI_TIMEOUT_SECONDS', 45),
        'language' => env('SIFT_AI_LANGUAGE', 'en'),
        'max_output_tokens' => (int) env('SIFT_AI_MAX_OUTPUT_TOKENS', 4096),
        'max_attempts' => (int) env('SIFT_AI_MAX_ATTEMPTS', 3),
        'batch_size' => (int) env('SIFT_AI_BATCH_SIZE', 20),
        'budget' => [
            'requests_per_day' => (int) env('SIFT_AI_REQUESTS_PER_DAY', 50),
            'input_tokens_per_day' => (int) env('SIFT_AI_INPUT_TOKENS_PER_DAY', 200_000),
            'cost_micro_usd_per_day' => (int) env('SIFT_AI_COST_MICRO_USD_PER_DAY', 500_000),
        ],
        'price' => [
            'input_micro_usd_per_million_tokens' => (int) env('SIFT_AI_INPUT_PRICE_MICRO_USD', 0),
            'output_micro_usd_per_million_tokens' => (int) env('SIFT_AI_OUTPUT_PRICE_MICRO_USD', 0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    |
    | The timezone whose days the daily facts are counted in (docs/08,
    | section 3). Changing it changes what a day is, so rebuild with
    | `php artisan analytics:rebuild` afterwards.
    |
    */

    'analytics' => [
        'timezone' => env('SIFT_ANALYTICS_TIMEZONE', 'Europe/Warsaw'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Discord delivery
    |--------------------------------------------------------------------------
    |
    | Bot credentials and API endpoints for real Discord DM and webhook
    | delivery when `sift.fakes.discord` is disabled (docs/07, sections 6 to 11).
    | Bot tokens and webhook URLs must never appear in logs or payloads.
    |
    */

    'discord' => [
        'bot_token' => env('SIFT_DISCORD_BOT_TOKEN'),
        'application_id' => env('SIFT_DISCORD_APPLICATION_ID') ?: null,
        'api_base' => rtrim((string) env('SIFT_DISCORD_API_BASE', 'https://discord.com/api/v10'), '/'),
        'timeout_seconds' => (int) env('SIFT_DISCORD_TIMEOUT_SECONDS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound source HTTP
    |--------------------------------------------------------------------------
    |
    | Limits for every request made on behalf of a source adapter (docs/09,
    | section 2). The user agent names the tool honestly and must not imitate a
    | browser. Content types are lowercase media types without parameters.
    |
    */

    'http' => [
        'user_agent' => env('SIFT_HTTP_USER_AGENT', 'Sift/0.1 (personal job-search tool; low-volume; policy-gated)'),
        'timeout_seconds' => (int) env('SIFT_HTTP_TIMEOUT', 10),
        'connect_timeout_seconds' => (int) env('SIFT_HTTP_CONNECT_TIMEOUT', 5),
        'max_redirects' => (int) env('SIFT_HTTP_MAX_REDIRECTS', 3),
        'max_response_bytes' => (int) env('SIFT_HTTP_MAX_RESPONSE_BYTES', 2 * 1024 * 1024),
        'hard_max_response_bytes' => (int) env('SIFT_HTTP_HARD_MAX_RESPONSE_BYTES', 10 * 1024 * 1024),
        'allowed_content_types' => [
            'text/html',
            'text/plain',
            'text/xml',
            'application/xml',
            'application/json',
            'application/ld+json',
            'application/rss+xml',
            'application/atom+xml',
        ],
    ],

];
