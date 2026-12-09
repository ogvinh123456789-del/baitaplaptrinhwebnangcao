<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

class ErrorHandler
{
    public function __construct(
        private Logger $logger,
        private bool $debug = false
    ) {}

    public function register(): void
    {
        set_exception_handler([$this, 'handleException']);
        set_error_handler([$this, 'handleError']);
    }

    public function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        $this->logger->error("PHP Error: {$message}", ['file' => $file, 'line' => $line]);
        return true;
    }

    public function handleException(Throwable $e): void
    {
        $this->logger->error('Unhandled Exception: ' . $e->getMessage(), [
            'exception' => get_class($e),
            'line' => $e->getLine(),
        ]);

        http_response_code(500);
        echo '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><title>Lỗi hệ thống</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}';
        echo '.box{max-width:520px;padding:2rem;border-radius:16px;background:#1e293b;border:1px solid #334155}</style></head><body><div class="box">';
        echo '<h2>Đã xảy ra lỗi xử lý yêu cầu</h2>';
        echo '<p>Hệ thống đã ghi nhận sự cố an toàn mà không hiển thị thông tin nội bộ nhạy cảm.</p>';
        if ($this->debug) {
            echo '<p style="color:#fbbf24;font-size:0.9rem;">Debug: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        }
        echo '<a href="index.php" style="color:#38bdf8;">Quay lại trang chủ</a></div></body></html>';
        exit;
    }
}
