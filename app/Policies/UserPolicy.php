<?php

namespace App\Policies;

use App\Models\User;

/** User administration is Admin-only (docs/04). */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin(); // Interim: admin-issued temporary password until mail/invitations are configured.
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, User $target): bool
    {
        return false; // Users are disabled, never deleted (audit integrity).
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
