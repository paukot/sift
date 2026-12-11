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

];
