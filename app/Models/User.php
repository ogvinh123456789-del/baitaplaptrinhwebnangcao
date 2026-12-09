<?php
declare(strict_types=1);

namespace App\Models;

class User
{
    public function __construct(
        private int $id,
        private string $username,
        private string $email,
        private string $fullName,
        private string $roleCode,
        private string $roleName,
        private int $isActive = 1,
        private array $permissions = []
    ) {}

    public function getId(): int { return $this->id; }
    public function getUsername(): string { return $this->username; }
    public function getEmail(): string { return $this->email; }
    public function getFullName(): string { return $this->fullName; }
    public function getRoleCode(): string { return $this->roleCode; }
    public function getRoleName(): string { return $this->roleName; }
    public function isActive(): bool { return $this->isActive === 1; }
    public function getPermissions(): array { return $this->permissions; }

    public function hasPermission(string $permissionCode): bool
    {
        if ($this->roleCode === 'admin') {
            return true;
        }
        return in_array($permissionCode, $this->permissions, true);
    }

    public function hasAnyRole(array $roles): bool
    {
        return in_array($this->roleCode, $roles, true);
    }
}
