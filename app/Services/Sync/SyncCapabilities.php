<?php

namespace App\Services\Sync;

/**
 * The synchronization capabilities Manager advertises to installations.
 */
class SyncCapabilities
{
    /**
     * Capabilities this code always supports.
     *
     * @var list<string>
     */
    public const array BUILT_IN = ['local-only-projects', 'sync-inventory'];

    /**
     * Built-in capabilities followed by configured ones, without duplicates.
     * safe-full-sync is only ever configured, never built in.
     *
     * @return list<string>
     */
    public function advertised(): array
    {
        /** @var list<string> $configured */
        $configured = config('devcraft.desktop_client.capabilities', []);

        return array_values(array_unique([...self::BUILT_IN, ...$configured]));
    }
}
