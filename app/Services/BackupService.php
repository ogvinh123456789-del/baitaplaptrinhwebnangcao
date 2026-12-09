<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\User;
use PDO;

class BackupService
{
    public function __construct(
        private Database $db,
        private string $backupDir,
        private AuditService $auditService
    ) {
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0775, true);
        }
    }

    public function createSnapshot(?User $actor): array
    {
        $timestamp = date('Ymd_His');
        $targetFile = rtrim($this->backupDir, '/') . "/lms_backup_{$timestamp}.sqlite";

        // SQLite online hot backup via VACUUM INTO
        $pdo = $this->db->getConnection();
        $escapedPath = str_replace("'", "''", $targetFile);
        $pdo->exec("VACUUM INTO '{$escapedPath}'");

        // Verify backup integrity
        $verifyPdo = new PDO('sqlite:' . $targetFile);
        $check = $verifyPdo->query('PRAGMA integrity_check;')->fetchColumn();
        $ok = (strtolower((string)$check) === 'ok');

        $this->auditService->record($actor, 'SQLITE_BACKUP_CREATED', 'database', basename($targetFile), [
            'integrity' => $check,
            'size_bytes' => file_exists($targetFile) ? filesize($targetFile) : 0,
        ]);

        return [
            'ok' => $ok,
            'file' => basename($targetFile),
            'integrity' => (string)$check,
            'message' => $ok
                ? "Sao lưu SQLite thành công ({$timestamp}), kiểm tra toàn vẹn: {$check}."
                : 'Sao lưu hoàn tất nhưng kiểm tra toàn vẹn có cảnh báo.',
        ];
    }

    public function listBackups(): array
    {
        if (!is_dir($this->backupDir)) {
            return [];
        }
        $files = glob(rtrim($this->backupDir, '/') . '/*.sqlite') ?: [];
        rsort($files);
        $list = [];
        foreach ($files as $f) {
            $list[] = [
                'name' => basename($f),
                'size_kb' => round((float)filesize($f) / 1024, 2),
                'modified' => date('Y-m-d H:i:s', (int)filemtime($f)),
            ];
        }
        return $list;
    }
}
