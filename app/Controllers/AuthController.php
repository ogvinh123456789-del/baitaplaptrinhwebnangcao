<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\CsrfTokenService;

class AuthController
{
    public function __construct(
        private AuthService $authService,
        private CsrfTokenService $csrf
    ) {}

    public function handlePost(string $action, array $post): array
    {
        if (!$this->csrf->verify($post['csrf_token'] ?? null)) {
            return ['type' => 'danger', 'message' => 'Xác thực CSRF token không hợp lệ. Vui lòng tải lại trang.'];
        }

        return match ($action) {
            'login' => $this->login($post),
            'register' => $this->register($post),
            'logout' => $this->logout(),
            default => ['type' => 'warning', 'message' => 'Hành động xác thực không được hỗ trợ.'],
        };
    }

    private function login(array $post): array
    {
        $res = $this->authService->login((string)($post['login'] ?? ''), (string)($post['password'] ?? ''));
        return ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message']];
    }

    private function register(array $post): array
    {
        $res = $this->authService->registerStudentAccount(
            (string)($post['username'] ?? ''),
            (string)($post['email'] ?? ''),
            (string)($post['full_name'] ?? ''),
            (string)($post['password'] ?? '')
        );
        return ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message']];
    }

    private function logout(): array
    {
        $this->authService->logout();
        return ['type' => 'info', 'message' => 'Bạn đã đăng xuất khỏi hệ thống.'];
    }
}
