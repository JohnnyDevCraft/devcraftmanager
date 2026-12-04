<?php

namespace App\Exceptions;

use Exception;

/**
 * A synchronization request conflicts with recorded state, for example a
 * duplicate batch number with different content or an epoch mismatch that
 * requires a full synchronization.
 */
class SyncConflictException extends Exception {}
