<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

abstract class BaseRepository
{
    protected PDO $db;
    protected string $table;

    public function __construct(PDO $db, string $table)
    {
        $this->db = $db;
        $this->table = $table;
    }

    public function countAll(): int
    {
        $stmt = $this->db->query("SELECT COUNT(*) AS cnt FROM {$this->table}");
        $row = $stmt->fetch();
        return (int)($row['cnt'] ?? 0);
    }

    public function findRowById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
