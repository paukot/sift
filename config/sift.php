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
