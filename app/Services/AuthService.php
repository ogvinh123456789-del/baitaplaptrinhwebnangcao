<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;

class AuthService
{
    public function __construct(
        private UserRepository $userRepo,
        private AuditService $auditService,
        private int $maxAttempts = 5,
        private int $lockSeconds = 300
    ) {}

    public function currentUser(): ?User
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $uid = $_SESSION['auth_user_id'] ?? null;
        if (!is_int($uid) && !is_numeric($uid)) {
            return null;
        }
        return $this->userRepo->findModelById((int)$uid);
    }

    public function login(string $login, string $password): array
    {
        $login = trim($login);
        if ($login === '' || $password === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập đầy đủ tên đăng nhập/email và mật khẩu.'];
        }

        $row = $this->userRepo->findRawByLogin($login);
        if (!$row) {
            $this->auditService->record(null, 'LOGIN_FAILED', 'auth', '0', ['login' => $login]);
            return ['ok' => false, 'message' => 'Thông tin đăng nhập không chính xác.'];
        }

        $now = time();
        if ((int)$row['locked_until'] > $now) {
            $remaining = (int)$row['locked_until'] - $now;
            return ['ok' => false, 'message' => "Tài khoản tạm khóa do đăng nhập sai nhiều lần. Thử lại sau {$remaining} giây."];
        }

        if ((int)$row['is_active'] !== 1) {
            return ['ok' => false, 'message' => 'Tài khoản đã bị vô hiệu hóa. Liên hệ quản trị viên.'];
        }

        if (!password_verify($password, (string)$row['password_hash'])) {
            $this->userRepo->recordFailedAttempt((int)$row['id'], $this->maxAttempts, $this->lockSeconds);
            $userModel = $this->userRepo->findModelById((int)$row['id']);
            $this->auditService->record($userModel, 'LOGIN_FAILED', 'user', (string)$row['id'], ['reason' => 'bad_password']);
            return ['ok' => false, 'message' => 'Thông tin đăng nhập không chính xác.'];
        }

        $this->userRepo->resetLoginAttempts((int)$row['id']);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        $_SESSION['auth_user_id'] = (int)$row['id'];
        $_SESSION['auth_role'] = (string)$row['role_code'];

        $user = $this->userRepo->findModelById((int)$row['id']);
        $this->auditService->record($user, 'LOGIN_SUCCESS', 'user', (string)$row['id'], ['username' => $row['username']]);

        return ['ok' => true, 'message' => 'Đăng nhập thành công.', 'user' => $user];
    }

    public function registerStudentAccount(string $username, string $email, string $fullName, string $password): array
    {
        $username = trim($username);
        $email = trim($email);
        $fullName = trim($fullName);

        if (!preg_match('/^[a-zA-Z0-9_]{4,24}$/', $username)) {
            return ['ok' => false, 'message' => 'Tên đăng nhập gồm 4-24 ký tự chữ, số hoặc dấu gạch dưới.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Email không hợp lệ.'];
        }
        if (mb_strlen($fullName) < 2) {
            return ['ok' => false, 'message' => 'Họ tên phải có ít nhất 2 ký tự.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'message' => 'Mật khẩu phải có tối thiểu 8 ký tự.'];
        }

        if ($this->userRepo->findRawByLogin($username) || $this->userRepo->findRawByLogin($email)) {
            return ['ok' => false, 'message' => 'Tên đăng nhập hoặc email đã tồn tại trong hệ thống.'];
        }

        $roleId = $this->userRepo->getRoleIdByCode('student') ?? 4;
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $newId = $this->userRepo->createUser($username, $email, $fullName, $hash, $roleId);

        $this->auditService->record(null, 'USER_REGISTERED', 'user', (string)$newId, ['username' => $username, 'role' => 'student']);
        return ['ok' => true, 'message' => 'Đăng ký tài khoản học viên thành công! Bạn có thể đăng nhập ngay.'];
    }

    public function logout(): void
    {
        $user = $this->currentUser();
        if ($user !== null) {
            $this->auditService->record($user, 'LOGOUT', 'user', (string)$user->getId(), ['username' => $user->getUsername()]);
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
        }
        session_destroy();
    }
}
