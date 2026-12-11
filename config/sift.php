<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default tenant and owner
    |--------------------------------------------------------------------------
    |
    | Sift runs as a single-owner application (docs/05, section 3). The owner
    | seeder creates one tenant and one owner account from these values. The
    | password has no default: it must be set with OWNER_PASSWORD, except in the
    | local and testing environments where the seeder falls back to the
    | documented development password.
    |
    */

    'tenant' => [
        'name' => env('TENANT_NAME', 'Default'),
    ],

    'owner' => [
        'name' => env('OWNER_NAME', 'Owner'),
        'email' => env('OWNER_EMAIL', 'owner@sift.test'),
        'password' => env('OWNER_PASSWORD'),
        'locale' => env('OWNER_LOCALE', 'en'),
        'timezone' => env('OWNER_TIMEZONE', 'UTC'),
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
        'intervals' => [
            'fake_source' => (int) env('SIFT_FAKE_SOURCE_INTERVAL_MINUTES', 1),
        ],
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
        'max_listings_per_run' => (int) env('SIFT_MAX_LISTINGS_PER_RUN', 100),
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
        'sources' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fake external services
    |--------------------------------------------------------------------------
    |
    | Local development and tests use fake Gemini and Discord adapters (docs/09,
    | section 10): no credentials, no network. They default to on in the local
    | and testing environments and off everywhere else. Real implementations
    | are not part of Phase 1, so turning a fake off makes the container throw
    | a clear exception when the service is requested.
    |
    */

    'fakes' => [
        'gemini' => (bool) env('SIFT_FAKE_GEMINI', in_array(env('APP_ENV'), ['local', 'testing'], true)),
        'discord' => (bool) env('SIFT_FAKE_DISCORD', in_array(env('APP_ENV'), ['local', 'testing'], true)),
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
