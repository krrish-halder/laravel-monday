<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Token
    |--------------------------------------------------------------------------
    |
    | A personal API token (Developers > API token in monday.com) or an app's
    | OAuth token. Use Monday::withToken() to send a different one per call.
    |
    */

    'token' => env('MONDAY_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | API Version
    |--------------------------------------------------------------------------
    |
    | Every request is pinned to this version. monday.com releases a new one
    | every quarter (01, 04, 07 and 10), and new versions can contain breaking
    | changes, so move to a newer version when you're ready.
    |
    | See https://developer.monday.com/api-reference/docs/api-versioning
    |
    */

    'api_version' => env('MONDAY_API_VERSION', '2026-10'),

    'url' => env('MONDAY_API_URL', 'https://api.monday.com/v2'),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | How many seconds to wait for a response.
    |
    */

    'timeout' => env('MONDAY_TIMEOUT', 30),

    // File uploads get longer, because big files take a while to send.
    'upload_timeout' => env('MONDAY_UPLOAD_TIMEOUT', 120),

    /*
    |--------------------------------------------------------------------------
    | Retries
    |--------------------------------------------------------------------------
    |
    | Rate-limited requests (HTTP 429) are retried after the wait monday.com
    | sends in the Retry-After header, up to "times" times. A wait longer than
    | "max_wait" seconds, and the daily call limit, aren't retried.
    |
    */

    'retry' => [
        'times' => env('MONDAY_RETRY_TIMES', 3),
        'max_wait' => env('MONDAY_RETRY_MAX_WAIT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Set your monday.com app's Signing Secret to accept only webhook requests
    | signed with it. monday.com only signs webhooks that were created with
    | the app's OAuth token, so leave it empty for webhooks you created with
    | a personal API token.
    |
    */

    'webhooks' => [
        'signing_secret' => env('MONDAY_SIGNING_SECRET'),
    ],

];
