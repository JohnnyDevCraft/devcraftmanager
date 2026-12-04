<?php

namespace App\Policies;

use App\Models\Installation;
use App\Models\User;

class InstallationPolicy
{
    /**
     * Any user with a role on the installation may view its synchronized data.
     */
    public function view(User $user, Installation $installation): bool
    {
        return $installation->roleFor($user) !== null;
    }

    /**
     * Owners, administrators and operators may queue directives.
     */
    public function manage(User $user, Installation $installation): bool
    {
        return $installation->roleFor($user)?->canManage() ?? false;
    }

    /**
     * Owners and administrators may change installation settings,
     * disconnect the installation and manage its members.
     */
    public function administer(User $user, Installation $installation): bool
    {
        return $installation->roleFor($user)?->canAdminister() ?? false;
    }
}
