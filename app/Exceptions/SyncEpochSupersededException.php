<?php

namespace App\Exceptions;

/**
 * A session or batch arrived under a source epoch that a newer epoch has
 * replaced for the installation. The message deliberately does not start with
 * "Source epoch changed for [": released clients read that prefix as a
 * request to run a Full session, which would loop under the old epoch.
 */
class SyncEpochSupersededException extends SyncConflictException
{
    public const string MESSAGE = 'This source epoch has been superseded by a newer one for this installation.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
