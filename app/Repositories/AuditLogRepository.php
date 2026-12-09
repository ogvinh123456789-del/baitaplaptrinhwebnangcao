<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\AuditLog;
use PDO;

class AuditLogRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'audit_logs');
    }

    public function insertLog(
        ?int $actorUserId,
        string $actorUsername,
        string $actorRole,
        string $action,
        string $entityType,
        string $entityId,
        array $details = [],
        string $ipAddress = '127.0.0.1'
    ): int {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (
                actor_user_id, actor_username, actor_role, action,
                entity_type, entity_id, details_json, ip_address
            ) VALUES (
                :actor_user_id, :actor_username, :actor_role, :action,
                :entity_type, :entity_id, :details_json, :ip_address
            )
        ");
        $stmt->execute([
            ':actor_user_id' => $actorUserId,
            ':actor_username' => $actorUsername,
            ':actor_role' => $actorRole,
            ':action' => $action,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':details_json' => json_encode($details, JSON_UNESCAPED_UNICODE),
            ':ip_address' => $ipAddress,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function getRecentLogs(int $limit = 40, string $actionFilter = ''): array
    {
        $limit = max(1, min(200, $limit));
        if ($actionFilter !== '') {
            $stmt = $this->db->prepare("
                SELECT * FROM audit_logs
                WHERE action LIKE :action
                ORDER BY id DESC LIMIT :limit
            ");
            $stmt->bindValue(':action', '%' . $actionFilter . '%');
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
        } else {
            $stmt = $this->db->prepare("SELECT * FROM audit_logs ORDER BY id DESC LIMIT :limit");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
        }

        $models = [];
        foreach ($rows as $row) {
            $models[] = new AuditLog(
                (int)$row['id'],
                $row['actor_user_id'] !== null ? (int)$row['actor_user_id'] : null,
                (string)$row['actor_username'],
                (string)$row['actor_role'],
                (string)$row['action'],
                (string)$row['entity_type'],
                (string)$row['entity_id'],
                (string)$row['details_json'],
                (string)$row['ip_address'],
                (string)$row['created_at']
            );
        }
        return $models;
    }
}
