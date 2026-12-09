<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repositories\AuditLogRepository;

class AuditService
{
    public function __construct(private AuditLogRepository $logRepo) {}

    public function record(?User $actor, string $action, string $entityType, string $entityId, array $details = []): void
    {
        $userId = $actor?->getId();
        $username = $actor?->getUsername() ?? 'guest';
        $role = $actor?->getRoleCode() ?? 'guest';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $this->logRepo->insertLog($userId, $username, $role, $action, $entityType, $entityId, $details, (string)$ip);
    }

    public function getRecentLogs(int $limit = 40, string $actionFilter = ''): array
    {
        return $this->logRepo->getRecentLogs($limit, $actionFilter);
    }
}
