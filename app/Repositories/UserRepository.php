<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use PDO;

class UserRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'users');
    }

    public function findRawByLogin(string $login): ?array
    {
        $stmt = $this->db->prepare("
            SELECT u.*, r.code AS role_code, r.name AS role_name
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE (u.username = :login OR u.email = :login)
            LIMIT 1
        ");
        $stmt->execute([':login' => trim($login)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findModelById(int $id): ?User
    {
        $stmt = $this->db->prepare("
            SELECT u.*, r.code AS role_code, r.name AS role_name
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE u.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $perms = $this->getPermissionsForRole((int)$row['role_id']);
        return new User(
            (int)$row['id'],
            (string)$row['username'],
            (string)$row['email'],
            (string)$row['full_name'],
            (string)$row['role_code'],
            (string)$row['role_name'],
            (int)$row['is_active'],
            $perms
        );
    }

    public function getPermissionsForRole(int $roleId): array
    {
        $stmt = $this->db->prepare("
            SELECT p.code
            FROM permissions p
            INNER JOIN role_permissions rp ON rp.permission_id = p.id
            WHERE rp.role_id = :role_id
        ");
        $stmt->execute([':role_id' => $roleId]);
        return array_column($stmt->fetchAll(), 'code');
    }

    public function getRoleIdByCode(string $code): ?int
    {
        $stmt = $this->db->prepare("SELECT id FROM roles WHERE code = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch();
        return $row ? (int)$row['id'] : null;
    }

    public function getAllRoles(): array
    {
        return $this->db->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll();
    }

    public function createUser(string $username, string $email, string $fullName, string $passwordHash, int $roleId): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO users (username, email, full_name, password_hash, role_id, is_active)
            VALUES (:username, :email, :full_name, :password_hash, :role_id, 1)
        ");
        $stmt->execute([
            ':username' => $username,
            ':email' => $email,
            ':full_name' => $fullName,
            ':password_hash' => $passwordHash,
            ':role_id' => $roleId,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function recordFailedAttempt(int $userId, int $maxAttempts, int $lockSeconds): void
    {
        $row = $this->findRowById($userId);
        if (!$row) {
            return;
        }
        $attempts = (int)$row['failed_attempts'] + 1;
        $lockedUntil = $attempts >= $maxAttempts ? (time() + $lockSeconds) : (int)$row['locked_until'];

        $stmt = $this->db->prepare("
            UPDATE users
            SET failed_attempts = :attempts, locked_until = :locked_until, updated_at = datetime('now', 'localtime')
            WHERE id = :id
        ");
        $stmt->execute([
            ':attempts' => $attempts,
            ':locked_until' => $lockedUntil,
            ':id' => $userId,
        ]);
    }

    public function resetLoginAttempts(int $userId): void
    {
        $stmt = $this->db->prepare("
            UPDATE users
            SET failed_attempts = 0, locked_until = 0, last_login_at = datetime('now', 'localtime'), updated_at = datetime('now', 'localtime')
            WHERE id = :id
        ");
        $stmt->execute([':id' => $userId]);
    }

    public function getAllUsersWithRoles(): array
    {
        return $this->db->query("
            SELECT u.id, u.username, u.email, u.full_name, u.is_active, u.last_login_at, u.created_at,
                   r.code AS role_code, r.name AS role_name, u.role_id
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            ORDER BY u.id ASC
        ")->fetchAll();
    }

    public function updateUserRoleAndStatus(int $userId, int $roleId, int $isActive): bool
    {
        $stmt = $this->db->prepare("
            UPDATE users
            SET role_id = :role_id, is_active = :is_active, updated_at = datetime('now', 'localtime')
            WHERE id = :id
        ");
        return $stmt->execute([
            ':role_id' => $roleId,
            ':is_active' => $isActive,
            ':id' => $userId,
        ]);
    }
}
