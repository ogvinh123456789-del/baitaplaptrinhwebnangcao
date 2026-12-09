<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Models\User;

class AuthMiddleware
{
    public function check(?User $user): bool
    {
        return $user !== null && $user->isActive();
    }
}
