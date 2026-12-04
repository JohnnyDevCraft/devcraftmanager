<?php

return [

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
