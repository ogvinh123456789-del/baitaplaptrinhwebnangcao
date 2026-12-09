<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;
    private string $sqlitePath;

    private function __construct(string $sqlitePath, string $schemaPath)
    {
        $this->sqlitePath = $sqlitePath;
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $isNewDb = !file_exists($sqlitePath) || filesize($sqlitePath) === 0;

        try {
            $this->pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $this->pdo->exec('PRAGMA foreign_keys = ON;');
            $this->pdo->exec('PRAGMA busy_timeout = 5000;');

            if ($isNewDb && file_exists($schemaPath)) {
                $sql = file_get_contents($schemaPath);
                if ($sql !== false) {
                    $this->pdo->exec($sql);
                }
            } else {
                // Ensure tables exist even if empty file existed
                $check = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
                if (!$check && file_exists($schemaPath)) {
                    $sql = file_get_contents($schemaPath);
                    if ($sql !== false) {
                        $this->pdo->exec($sql);
                    }
                }
            }
        } catch (PDOException $e) {
            throw new RuntimeException('Không thể kết nối cơ sở dữ liệu SQLite: ' . $e->getMessage());
        }
    }

    public static function getInstance(string $sqlitePath, string $schemaPath): self
    {
        if (self::$instance === null) {
            self::$instance = new self($sqlitePath, $schemaPath);
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function getSqlitePath(): string
    {
        return $this->sqlitePath;
    }

    public function beginTransaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    public function rollBack(): bool
    {
        if ($this->pdo->inTransaction()) {
            return $this->pdo->rollBack();
        }
        return false;
    }

    private function __clone() {}
    public function __wakeup()
    {
        throw new RuntimeException('Cannot unserialize singleton');
    }
}
