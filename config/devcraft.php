<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brand name
    |--------------------------------------------------------------------------
    |
    | The product name shown in page titles and the brand lockup. It is kept
    | separate from APP_NAME, which also drives the session cookie, cache
    | prefix and Redis prefix.
    |
    */

    'brand_name' => 'DevCraft Manager',

    /*
    |--------------------------------------------------------------------------
    | Synchronization limits
    |--------------------------------------------------------------------------
    |
    | Configurable limits for the synchronization API. Batches above the
    | record limit and documents above the byte limit are rejected so a
    | misbehaving installation cannot overwhelm the Manager.
    |
    */

    'sync' => [
        'max_batch_records' => env('DEVCRAFT_SYNC_MAX_BATCH_RECORDS', 500),
        'max_document_bytes' => env('DEVCRAFT_SYNC_MAX_DOCUMENT_BYTES', 5 * 1024 * 1024),

        // An unfinished session with no batch for this many hours is closed as
        // abandoned when the installation starts another one.
        'abandoned_session_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Desktop client discovery
    |--------------------------------------------------------------------------
    |
    | The public (PKCE, no secret) OAuth client that DevCraft desktop
    | installations use, published unauthenticated at
    | GET /api/v1/oauth/desktop-client. The client must exist, be public,
    | not revoked and have exactly the redirect below, or the endpoint
    | answers 404. Manager always advertises its built-in capabilities
    | (local-only-projects, sync-inventory); the comma-separated list below
    | adds to them. Add "safe-full-sync" only after the operator has verified
    | the deployed Manager: it lets clients run Full and Reconciliation
    | sessions.
    |
    */

    'desktop_client' => [
        'client_id' => env('DEVCRAFT_DESKTOP_CLIENT_ID'),
        'redirect_uri' => 'http://127.0.0.1:53682/callback',
        'scopes' => ['sync'],
        'protocol_version' => '1',
        'capabilities' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('DEVCRAFT_SYNC_CAPABILITIES', '')),
        ))),
        'requests_per_minute' => env('DEVCRAFT_DESKTOP_CLIENT_REQUESTS_PER_MINUTE', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Directives
    |--------------------------------------------------------------------------
    */

    'directives' => [
        // Default lifetime of a queued directive before it expires, in minutes.
        'default_ttl_minutes' => env('DEVCRAFT_DIRECTIVE_TTL_MINUTES', 24 * 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Staleness
    |--------------------------------------------------------------------------
    |
    | Synchronized data older than this many minutes is flagged as stale in
    | the dashboard and MCP responses.
    |
    */

    'stale_after_minutes' => env('DEVCRAFT_STALE_AFTER_MINUTES', 15),
];
