<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => $_ENV['APP_NAME'] ?? 'EduLMS OOP Pro',
        'env' => $_ENV['APP_ENV'] ?? 'local',
        'debug' => filter_var($_ENV['APP_DEBUG'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim($_ENV['APP_URL'] ?? 'http://localhost:8080', '/'),
        'timezone' => 'Asia/Ho_Chi_Minh',
    ],
    'db' => [
        'driver' => 'sqlite',
        'path' => dirname(__DIR__) . '/' . ltrim($_ENV['DB_SQLITE_PATH'] ?? 'storage/database/lms_training.sqlite', '/'),
        'backup_dir' => dirname(__DIR__) . '/storage/backups',
    ],
    'security' => [
        'session_name' => $_ENV['SESSION_NAME'] ?? 'EDULMS_SESSID',
        'session_lifetime' => (int)($_ENV['SESSION_LIFETIME'] ?? 7200),
        'max_login_attempts' => (int)($_ENV['MAX_LOGIN_ATTEMPTS'] ?? 5),
        'login_lock_seconds' => (int)($_ENV['LOGIN_LOCK_SECONDS'] ?? 300),
    ],
    'paths' => [
        'root' => dirname(__DIR__),
        'logs' => dirname(__DIR__) . '/storage/logs',
        'backups' => dirname(__DIR__) . '/storage/backups',
        'views' => dirname(__DIR__) . '/views',
    ],
];
