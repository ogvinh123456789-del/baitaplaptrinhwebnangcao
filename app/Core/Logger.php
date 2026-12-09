<?php
declare(strict_types=1);

namespace App\Core;

class Logger
{
    private string $logFile;

    public function __construct(string $logDir, string $filename = 'app.log')
    {
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true);
        }
        $this->logFile = rtrim($logDir, '/') . '/' . $filename;
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    private function write(string $level, string $message, array $context): void
    {
        // Strip sensitive keys from log context
        $sanitized = $this->sanitizeContext($context);
        $line = sprintf(
            "[%s] [%s] %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $message,
            empty($sanitized) ? '' : json_encode($sanitized, JSON_UNESCAPED_UNICODE)
        );
        @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
    }

    private function sanitizeContext(array $context): array
    {
        $forbidden = ['password', 'password_hash', 'csrf_token', 'token', 'secret', 'id_card'];
        $clean = [];
        foreach ($context as $k => $v) {
            if (in_array(strtolower((string)$k), $forbidden, true)) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = $this->sanitizeContext($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    public function getRecentLines(int $limit = 60): array
    {
        if (!file_exists($this->logFile)) {
            return [];
        }
        $lines = file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_slice($lines, -$limit);
    }
}
