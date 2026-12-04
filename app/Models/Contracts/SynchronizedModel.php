<?php

namespace App\Models\Contracts;

/**
 * Marker contract for entities synchronized from a DevCraft installation.
 * Implementations use soft deletes and carry the common synchronized fields.
 */
interface SynchronizedModel
{
    /**
     * @return bool
     */
    public function trashed();

    /**
     * @return bool
     */
    public function restore();
}
