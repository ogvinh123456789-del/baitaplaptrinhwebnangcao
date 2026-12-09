<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Models\User;

class RoleMiddleware
{
    public function hasRole(?User $user, array $allowedRoles): bool
    {
        if ($user === null || !$user->isActive()) {
            return false;
        }
        return $user->hasAnyRole($allowedRoles);
    }

    public function hasPermission(?User $user, string $permission): bool
    {
        if ($user === null || !$user->isActive()) {
            return false;
        }
        return $user->hasPermission($permission);
    }
}
