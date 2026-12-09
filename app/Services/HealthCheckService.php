<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class HealthCheckService
{
    public function __construct(
        private Database $db,
        private string $logDir,
        private string $backupDir
    ) {}

    public function runChecks(): array
    {
        $pdo = $this->db->getConnection();
        $integrity = (string)$pdo->query('PRAGMA integrity_check;')->fetchColumn();
        $fkEnabled = (int)$pdo->query('PRAGMA foreign_keys;')->fetchColumn() === 1;
        $sqliteVersion = (string)$pdo->query('SELECT sqlite_version();')->fetchColumn();

        return [
            'php_version' => PHP_VERSION,
            'pdo_sqlite' => extension_loaded('pdo_sqlite'),
            'sqlite_version' => $sqliteVersion,
            'db_integrity' => $integrity,
            'foreign_keys' => $fkEnabled,
            'log_dir_writable' => is_dir($this->logDir) && is_writable($this->logDir),
            'backup_dir_writable' => is_dir($this->backupDir) && is_writable($this->backupDir),
            'db_file_size_kb' => file_exists($this->db->getSqlitePath()) ? round((float)filesize($this->db->getSqlitePath()) / 1024, 2) : 0,
        ];
    }
}
