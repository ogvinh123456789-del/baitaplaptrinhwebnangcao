<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Controllers\AuthController;
use App\Controllers\EnrollmentController;
use App\Controllers\StudentController;
use App\Core\ConfigManager;
use App\Core\Database;
use App\Core\ErrorHandler;
use App\Core\Logger;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Middleware\SecurityMiddleware;
use App\Repositories\AuditLogRepository;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\ResultRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Services\CsrfTokenService;
use App\Services\DataMaskingService;
use App\Services\EnrollmentService;
use App\Services\HealthCheckService;
use App\Services\StudentService;
use App\Validators\StudentValidator;

// Load .env if present
$envPath = dirname(__DIR__) . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $val = trim($v);
        if (strlen($val) >= 2 && (($val[0] === '"' && substr($val, -1) === '"') || ($val[0] === "'" && substr($val, -1) === "'"))) {
            $val = substr($val, 1, -1);
        }
        $_ENV[trim($k)] = $val;
    }
}

$config = new ConfigManager(require dirname(__DIR__) . '/config/config.php');
date_default_timezone_set((string)$config->get('app.timezone', 'Asia/Ho_Chi_Minh'));

$logger = new Logger((string)$config->get('paths.logs'), 'app.log');
$errorHandler = new ErrorHandler($logger, (bool)$config->get('app.debug', false));
$errorHandler->register();

$security = new SecurityMiddleware();
$security->applySecurityHeaders();
$security->configureSession(
    (string)$config->get('security.session_name', 'EDULMS_SESSID'),
    (int)$config->get('security.session_lifetime', 7200)
);

$db = Database::getInstance(
    (string)$config->get('db.path'),
    dirname(__DIR__) . '/database/schema_sqlite.sql'
);
$pdo = $db->getConnection();

$userRepo = new UserRepository($pdo);
$studentRepo = new StudentRepository($pdo);
$courseRepo = new CourseRepository($pdo);
$enrollmentRepo = new EnrollmentRepository($pdo);
$resultRepo = new ResultRepository($pdo);
$auditRepo = new AuditLogRepository($pdo);

$auditService = new AuditService($auditRepo);
$csrf = new CsrfTokenService();
$maskingService = new DataMaskingService();
$authService = new AuthService(
    $userRepo,
    $auditService,
    (int)$config->get('security.max_login_attempts', 5),
    (int)$config->get('security.login_lock_seconds', 300)
);
$studentService = new StudentService($studentRepo, new StudentValidator(), $auditService);
$enrollmentService = new EnrollmentService($db, $courseRepo, $enrollmentRepo, $studentRepo, $auditService);
$backupService = new BackupService($db, (string)$config->get('db.backup_dir'), $auditService);
$healthService = new HealthCheckService($db, (string)$config->get('paths.logs'), (string)$config->get('db.backup_dir'));

$authController = new AuthController($authService, $csrf);
$studentController = new StudentController($studentService, $csrf);
$enrollmentController = new EnrollmentController($enrollmentService, $courseRepo, $auditService, $csrf);

$authMiddleware = new AuthMiddleware();
$roleMiddleware = new RoleMiddleware();

$flash = null;
$validationErrors = [];

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $currentUser = $authService->currentUser();

    if (in_array($action, ['login', 'register', 'logout'], true)) {
        $flash = $authController->handlePost($action, $_POST);
    } elseif ($authMiddleware->check($currentUser)) {
        if (in_array($action, ['create_student', 'update_student', 'delete_student'], true)) {
            $res = $studentController->handlePost($currentUser, $action, $_POST);
            $flash = ['type' => $res['type'], 'message' => $res['message']];
            $validationErrors = $res['errors'] ?? [];
        } elseif (in_array($action, ['enroll_course', 'cancel_enrollment', 'create_course'], true)) {
            $flash = $enrollmentController->handlePost($currentUser, $action, $_POST);
        } elseif ($action === 'save_grade') {
            if (!$csrf->verify($_POST['csrf_token'] ?? null)) {
                $flash = ['type' => 'danger', 'message' => 'CSRF token không hợp lệ.'];
            } elseif (!$roleMiddleware->hasRole($currentUser, ['admin', 'manager', 'instructor'])) {
                $flash = ['type' => 'danger', 'message' => 'Bạn không có quyền nhập điểm học tập.'];
            } else {
                $sid = (int)($_POST['student_id'] ?? 0);
                $cid = (int)($_POST['course_id'] ?? 0);
                $mid = max(0.0, min(10.0, (float)($_POST['midterm_score'] ?? 0)));
                $fin = max(0.0, min(10.0, (float)($_POST['final_score'] ?? 0)));
                $gradeRes = $resultRepo->upsertGrade($sid, $cid, $mid, $fin);
                $auditService->record($currentUser, 'GRADE_SAVED', 'result', "{$sid}-{$cid}", $gradeRes);
                $flash = [
                    'type' => 'success',
                    'message' => "Đã lưu điểm: Tổng kết {$gradeRes['total']} ({$gradeRes['grade_letter']}), GPA tích lũy: {$gradeRes['gpa4']}.",
                ];
            }
        } elseif ($action === 'update_user_role') {
            if (!$csrf->verify($_POST['csrf_token'] ?? null)) {
                $flash = ['type' => 'danger', 'message' => 'CSRF token không hợp lệ.'];
            } elseif (!$roleMiddleware->hasRole($currentUser, ['admin'])) {
                $flash = ['type' => 'danger', 'message' => 'Chỉ Quản trị viên mới được phân quyền người dùng.'];
            } else {
                $uid = (int)($_POST['user_id'] ?? 0);
                $rid = (int)($_POST['role_id'] ?? 4);
                $active = isset($_POST['is_active']) ? 1 : 0;
                $userRepo->updateUserRoleAndStatus($uid, $rid, $active);
                $auditService->record($currentUser, 'USER_ROLE_UPDATED', 'user', (string)$uid, ['role_id' => $rid, 'is_active' => $active]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật vai trò và trạng thái tài khoản.'];
            }
        } elseif ($action === 'trigger_backup') {
            if (!$csrf->verify($_POST['csrf_token'] ?? null)) {
                $flash = ['type' => 'danger', 'message' => 'CSRF token không hợp lệ.'];
            } elseif (!$roleMiddleware->hasRole($currentUser, ['admin', 'manager'])) {
                $flash = ['type' => 'danger', 'message' => 'Bạn không có quyền thực hiện sao lưu cơ sở dữ liệu.'];
            } else {
                $bRes = $backupService->createSnapshot($currentUser);
                $flash = ['type' => $bRes['ok'] ? 'success' : 'warning', 'message' => $bRes['message']];
            }
        }
    } else {
        $flash = ['type' => 'warning', 'message' => 'Vui lòng đăng nhập để thực hiện thao tác này.'];
    }
}

$user = $authService->currentUser();
$tab = (string)($_GET['tab'] ?? 'overview');
$allowedTabs = ['overview', 'auth', 'students', 'courses', 'database', 'deploy'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

$searchKw = trim((string)($_GET['q'] ?? ''));
$deptFilter = (int)($_GET['dept'] ?? 0);
$pageNum = max(1, (int)($_GET['page'] ?? 1));
$inspectStudentId = (int)($_GET['inspect_student'] ?? 0);
$logActionFilter = trim((string)($_GET['log_action'] ?? ''));

$departments = $studentRepo->getDepartments();
$classes = $studentRepo->getClasses();
$courses = $courseRepo->findAllModels($searchKw);
$allCourses = $courseRepo->findAllModels('');
$allStudentsList = $studentRepo->searchPaginated('', 0, 1, 50)['items'];
$studentsData = $user ? $studentService->listStudents($user, $searchKw, $deptFilter, $pageNum) : ['items' => [], 'total' => $studentRepo->countAll(), 'page' => 1, 'total_pages' => 1];
$enrollments = $user ? $enrollmentRepo->getEnrollmentsForUserOrAll($user->getId(), $user->hasAnyRole(['admin', 'manager', 'instructor'])) : [];
$resultsList = $resultRepo->getAllWithDetails();
$auditLogs = $auditService->getRecentLogs(35, $logActionFilter);
$usersList = $userRepo->getAllUsersWithRoles();
$rolesList = $userRepo->getAllRoles();
$backupsList = $backupService->listBackups();
$healthInfo = $healthService->runChecks();

$inspectedStudent = null;
$inspectedMessage = null;
if ($inspectStudentId > 0 && $user) {
    $inspRes = $studentService->getStudentDetail($user, $inspectStudentId);
    if ($inspRes['ok']) {
        $inspectedStudent = $inspRes['student'];
    } else {
        $inspectedMessage = $inspRes['message'];
    }
}

function e(?string $val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$csrfToken = $csrf->getToken();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e((string)$config->get('app.name')) ?> — 5 Labs PHP OOP &amp; SQLite</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --bg-canvas: #090d16;
            --bg-surface: rgba(17, 24, 39, 0.78);
            --bg-card: rgba(23, 33, 53, 0.72);
            --bg-elevated: #1e293b;
            --border-subtle: rgba(148, 163, 184, 0.16);
            --border-accent: rgba(56, 189, 248, 0.45);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --accent-cyan: #38bdf8;
            --accent-indigo: #818cf8;
            --accent-emerald: #34d399;
            --accent-amber: #fbbf24;
            --accent-rose: #fb7185;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(circle at 12% 10%, rgba(56, 189, 248, 0.14), transparent 36%),
                radial-gradient(circle at 88% 15%, rgba(129, 140, 248, 0.14), transparent 38%),
                radial-gradient(circle at 50% 95%, rgba(52, 211, 153, 0.08), transparent 45%),
                var(--bg-canvas);
            color: var(--text-primary);
            min-height: 100vh;
        }

        code, pre, .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }

        .glass-panel {
            background: var(--bg-surface);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
        }

        .glass-card {
            background: var(--bg-card);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .glass-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-accent);
            box-shadow: 0 12px 30px rgba(2, 6, 23, 0.45);
        }

        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.3);
            color: var(--accent-cyan);
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }

        .hero-gradient-text {
            background: linear-gradient(120deg, #ffffff 10%, #7dd3fc 55%, #a5b4fc 95%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .nav-pill-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding: 8px;
            border-radius: 16px;
            background: rgba(15, 23, 42, 0.85);
            border: 1px solid var(--border-subtle);
        }

        .nav-tab-link {
            text-decoration: none;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.9rem;
            padding: 10px 16px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.18s ease;
        }

        .nav-tab-link:hover {
            color: var(--text-primary);
            background: rgba(51, 65, 85, 0.45);
        }

        .nav-tab-link.active {
            color: #061220;
            background: linear-gradient(135deg, #38bdf8, #818cf8);
            box-shadow: 0 6px 20px rgba(56, 189, 248, 0.28);
        }

        .kpi-value {
            font-size: 1.85rem;
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }

        .table-dark-custom {
            --bs-table-bg: transparent;
            --bs-table-color: var(--text-primary);
            --bs-table-border-color: rgba(148, 163, 184, 0.14);
            --bs-table-hover-bg: rgba(56, 189, 248, 0.07);
        }

        .table-dark-custom th {
            color: var(--text-secondary);
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 700;
            border-bottom-width: 1px;
        }

        .form-control, .form-select {
            background-color: rgba(15, 23, 42, 0.82);
            border: 1px solid rgba(148, 163, 184, 0.22);
            color: var(--text-primary);
            border-radius: 10px;
        }

        .form-control:focus, .form-select:focus {
            background-color: rgba(15, 23, 42, 0.95);
            border-color: var(--accent-cyan);
            color: var(--text-primary);
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.18);
        }

        .form-control::placeholder {
            color: #64748b;
        }

        .btn-glow {
            background: linear-gradient(135deg, #0ea5e9, #6366f1);
            border: none;
            color: #fff;
            font-weight: 600;
            border-radius: 10px;
            box-shadow: 0 6px 18px rgba(14, 165, 233, 0.28);
        }

        .btn-glow:hover {
            filter: brightness(1.08);
            color: #fff;
        }

        .demo-chip {
            cursor: pointer;
            padding: 8px 12px;
            border-radius: 12px;
            background: rgba(30, 41, 59, 0.85);
            border: 1px solid rgba(148, 163, 184, 0.2);
            transition: all 0.15s ease;
        }

        .demo-chip:hover {
            border-color: var(--accent-cyan);
            background: rgba(56, 189, 248, 0.12);
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            background: var(--accent-emerald);
            box-shadow: 0 0 8px var(--accent-emerald);
        }
    </style>
</head>
<body>
<div class="container py-4 py-lg-5">
    <!-- Top Header -->
    <header class="glass-panel p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="brand-badge"><span class="status-dot"></span> PHP 8.x OOP · MVC · Repository · Service · SQLite PDO</span>
                    <span class="badge rounded-pill text-bg-dark border border-secondary px-3 py-2">58 Giờ Thực Hành · 05 Bài Lab</span>
                </div>
                <h1 class="display-6 fw-extrabold hero-gradient-text mb-2">
                    Hệ thống Quản lý Đào tạo Trực tuyến
                </h1>
                <p class="text-secondary mb-0 fs-6">
                    Tích hợp trọn vẹn <strong>Lab 01 → Lab 05</strong> (RBAC &amp; Session bảo mật, Quản lý Học viên &amp; Che dữ liệu PII,
                    Khóa học &amp; Phòng chống SQLi/XSS/CSRF/IDOR, Audit Log &amp; SQLite Trigger/Backup, Triển khai &amp; Health Check).
                </p>
            </div>
            <div class="col-lg-4">
                <div class="glass-card p-3">
                    <?php if ($user): ?>
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <div class="small text-secondary">Đang đăng nhập</div>
                                <div class="fw-bold fs-6"><?= e($user->getFullName()) ?></div>
                                <div class="font-mono small text-info">@<?= e($user->getUsername()) ?></div>
                            </div>
                            <span class="badge bg-info-subtle text-info border border-info-subtle px-3 py-2">
                                <?= e($user->getRoleName()) ?>
                            </span>
                        </div>
                        <form method="POST" class="mt-3 d-flex gap-2">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="logout">
                            <a href="?tab=auth" class="btn btn-sm btn-outline-light flex-grow-1">Tài khoản &amp; RBAC</a>
                            <button type="submit" class="btn btn-sm btn-outline-danger">Đăng xuất</button>
                        </form>
                    <?php else: ?>
                        <div class="small text-secondary mb-1">Chế độ khách (Guest)</div>
                        <div class="fw-semibold mb-2">Đăng nhập để thao tác đầy đủ 5 Lab</div>
                        <div class="small text-secondary font-mono mb-3">Mật khẩu mẫu: <span class="text-warning">Password@123</span></div>
                        <a href="?tab=auth" class="btn btn-glow w-100 btn-sm py-2">Đăng nhập / Đăng ký ngay</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Navigation Bar -->
        <nav class="nav-pill-bar mt-4" aria-label="Điều hướng module Lab">
            <?php
            $tabsMeta = [
                'overview' => 'Tổng quan 5 Lab',
                'auth' => 'Lab 01: Auth & RBAC',
                'students' => 'Lab 02: Học viên & PII',
                'courses' => 'Lab 03: Khóa học & Bảo mật',
                'database' => 'Lab 04: SQLite, Điểm & Audit Log',
                'deploy' => 'Lab 05: Backup, Health & Deploy',
            ];
            foreach ($tabsMeta as $key => $label):
                $activeClass = $tab === $key ? 'active' : '';
            ?>
                <a class="nav-tab-link <?= $activeClass ?>" href="?tab=<?= e($key) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </header>

    <!-- Flash Notification -->
    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type']) ?> glass-panel border-0 shadow-sm mb-4" role="alert">
            <div class="fw-semibold"><?= e($flash['message']) ?></div>
            <?php if (!empty($validationErrors)): ?>
                <ul class="mb-0 mt-2 small">
                    <?php foreach ($validationErrors as $field => $errMsg): ?>
                        <li><strong><?= e($field) ?>:</strong> <?= e($errMsg) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- KPI Strip -->
    <section class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="glass-card p-3 h-100">
                <div class="text-secondary small">Hồ sơ Học viên (SQLite)</div>
                <div class="kpi-value text-info mt-1"><?= (int)$studentRepo->countAll() ?></div>
                <div class="small text-secondary mt-1">CRUD + Masking PII + IDOR Guard</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="glass-card p-3 h-100">
                <div class="text-secondary small">Khóa học Đào tạo</div>
                <div class="kpi-value text-primary-emphasis mt-1" style="color:#a5b4fc;"><?= count($allCourses) ?></div>
                <div class="small text-secondary mt-1">PDO Prepared + Transaction Enroll</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="glass-card p-3 h-100">
                <div class="text-secondary small">Bản ghi Audit Log</div>
                <div class="kpi-value mt-1" style="color:#34d399;"><?= (int)$auditRepo->countAll() ?></div>
                <div class="small text-secondary mt-1">Service + SQLite Trigger tự động</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="glass-card p-3 h-100">
                <div class="text-secondary small">Dung lượng SQLite</div>
                <div class="kpi-value mt-1" style="color:#fbbf24;"><?= e((string)$healthInfo['db_file_size_kb']) ?> <span class="fs-6 fw-normal">KB</span></div>
                <div class="small text-secondary mt-1">Integrity: <span class="text-success fw-semibold"><?= e((string)$healthInfo['db_integrity']) ?></span></div>
            </div>
        </div>
    </section>

    <?php if ($tab === 'overview'): ?>
        <!-- OVERVIEW 5 LABS -->
        <div class="row g-4">
            <?php
            $labsOverview = [
                [
                    'code' => 'LAB 01 · 10h',
                    'title' => 'Đăng nhập & Phân quyền RBAC',
                    'desc' => 'Class User, Role, Permission, UserRepository, AuthService, AuthController, AuthMiddleware & RoleMiddleware. Hỗ trợ 4 vai trò: admin, manager, instructor, student.',
                    'tab' => 'auth',
                    'color' => '#38bdf8',
                ],
                [
                    'code' => 'LAB 02 · 10h',
                    'title' => 'Quản lý Học viên & Bảo vệ PII',
                    'desc' => 'Student, StudentRepository, StudentValidator, StudentService, StudentController, DataMaskingService che SĐT/CCCD/Email theo vai trò và chống IDOR.',
                    'tab' => 'students',
                    'color' => '#818cf8',
                ],
                [
                    'code' => 'LAB 03 · 14h',
                    'title' => 'Ứng dụng Web An toàn (OOP)',
                    'desc' => 'Course, Enrollment, CourseRepository, EnrollmentRepository, EnrollmentService, ValidatorInterface, InputValidator, CsrfTokenService & EnrollmentController.',
                    'tab' => 'courses',
                    'color' => '#34d399',
                ],
                [
                    'code' => 'LAB 04 · 12h',
                    'title' => 'Cơ sở dữ liệu SQLite & Nhật ký',
                    'desc' => 'BaseRepository, ResultRepository, AuditLog, AuditLogRepository, AuditService, SQLite Trigger cho students & results, Transaction & Rollback.',
                    'tab' => 'database',
                    'color' => '#fbbf24',
                ],
                [
                    'code' => 'LAB 05 · 12h',
                    'title' => 'Triển khai, Backup & Health Check',
                    'desc' => 'ConfigManager, Database, Logger, ErrorHandler, SecurityMiddleware, BackupService (VACUUM INTO + Integrity Check) & HealthCheckService.',
                    'tab' => 'deploy',
                    'color' => '#fb7185',
                ],
            ];
            foreach ($labsOverview as $item):
            ?>
                <div class="col-md-6 col-xl-4">
                    <div class="glass-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <span class="badge rounded-pill mb-3 px-3 py-2" style="background: rgba(255,255,255,0.06); color: <?= e($item['color']) ?>; border: 1px solid rgba(255,255,255,0.12);">
                                <?= e($item['code']) ?>
                            </span>
                            <h3 class="h5 fw-bold mb-2"><?= e($item['title']) ?></h3>
                            <p class="text-secondary small mb-4"><?= e($item['desc']) ?></p>
                        </div>
                        <a href="?tab=<?= e($item['tab']) ?>" class="btn btn-sm btn-outline-light align-self-start px-3">
                            Mở module thực hành →
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="col-md-6 col-xl-4">
                <div class="glass-card p-4 h-100 d-flex flex-column justify-content-between" style="border-style:dashed;">
                    <div>
                        <span class="badge rounded-pill bg-success-subtle text-success mb-3 px-3 py-2">TÀI KHOẢN TEST NHANH</span>
                        <h3 class="h5 fw-bold mb-2">4 Vai trò Mẫu Sẵn Sàng</h3>
                        <p class="text-secondary small mb-2">Mật khẩu chung cho tất cả tài khoản demo: <code class="text-warning">Password@123</code></p>
                        <ul class="list-unstyled small text-secondary mb-3">
                            <li>• <strong class="text-light">admin</strong>: Quản trị viên (full quyền)</li>
                            <li>• <strong class="text-light">canbo01</strong>: Cán bộ quản lý (học viên, khóa học, log)</li>
                            <li>• <strong class="text-light">giangvien01</strong>: Giảng viên (nhập điểm)</li>
                            <li>• <strong class="text-light">hocvien01</strong>: Học viên (đăng ký môn, xem hồ sơ mình)</li>
                        </ul>
                    </div>
                    <a href="?tab=auth" class="btn btn-sm btn-glow align-self-start px-3">Đi tới trang Đăng nhập</a>
                </div>
            </div>
        </div>

    <?php elseif ($tab === 'auth'): ?>
        <!-- LAB 01: AUTH & RBAC -->
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="glass-panel p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Đăng nhập Hệ thống</h2>
                    <form method="POST" id="loginForm">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="login">
                        <div class="mb-3">
                            <label class="form-label small text-secondary">Tên đăng nhập hoặc Email</label>
                            <input type="text" name="login" id="loginInput" class="form-control" placeholder="ví dụ: admin hoặc hocvien01" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-secondary">Mật khẩu</label>
                            <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Password@123" required>
                        </div>
                        <button type="submit" class="btn btn-glow w-100 py-2">Xác thực &amp; Tạo Phiên (session_regenerate_id)</button>
                    </form>

                    <div class="mt-4 pt-3 border-top border-secondary-subtle">
                        <div class="small text-secondary mb-2">Điền nhanh tài khoản kiểm thử (mật khẩu <code class="text-warning">Password@123</code>):</div>
                        <div class="row g-2 small">
                            <div class="col-6"><div class="demo-chip" onclick="fillDemo('admin')"><strong>admin</strong><div class="text-secondary">Quản trị viên</div></div></div>
                            <div class="col-6"><div class="demo-chip" onclick="fillDemo('canbo01')"><strong>canbo01</strong><div class="text-secondary">Cán bộ QL</div></div></div>
                            <div class="col-6"><div class="demo-chip" onclick="fillDemo('giangvien01')"><strong>giangvien01</strong><div class="text-secondary">Giảng viên</div></div></div>
                            <div class="col-6"><div class="demo-chip" onclick="fillDemo('hocvien01')"><strong>hocvien01</strong><div class="text-secondary">Học viên</div></div></div>
                        </div>
                    </div>
                </div>

                <div class="glass-panel p-4">
                    <h2 class="h5 fw-bold mb-3">Đăng ký Tài khoản Học viên</h2>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="register">
                        <div class="mb-2">
                            <label class="form-label small text-secondary">Tên đăng nhập (4-24 ký tự)</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small text-secondary">Họ và tên</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small text-secondary">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-secondary">Mật khẩu (tối thiểu 8 ký tự)</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-outline-info w-100">Đăng ký tài khoản (Role: student)</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="glass-panel p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Danh sách Tài khoản &amp; Phân quyền RBAC</h2>
                    <div class="table-responsive">
                        <table class="table table-dark-custom table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th>Tài khoản</th>
                                <th>Họ tên</th>
                                <th>Vai trò</th>
                                <th>Trạng thái</th>
                                <?php if ($user && $user->hasRole('admin') || ($user && $user->getRoleCode() === 'admin')): ?>
                                    <th>Phân quyền</th>
                                <?php endif; ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($usersList as $uRow): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold font-mono small">@<?= e((string)$uRow['username']) ?></div>
                                        <div class="text-secondary small"><?= e((string)$uRow['email']) ?></div>
                                    </td>
                                    <td><?= e((string)$uRow['full_name']) ?></td>
                                    <td><span class="badge bg-primary-subtle text-primary-emphasis"><?= e((string)$uRow['role_name']) ?></span></td>
                                    <td>
                                        <?php if ((int)$uRow['is_active'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success">Hoạt động</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger">Khóa</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($user && $user->getRoleCode() === 'admin'): ?>
                                        <td>
                                            <form method="POST" class="d-flex align-items-center gap-1">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="update_user_role">
                                                <input type="hidden" name="user_id" value="<?= (int)$uRow['id'] ?>">
                                                <select name="role_id" class="form-select form-select-sm" style="width:auto;">
                                                    <?php foreach ($rolesList as $r): ?>
                                                        <option value="<?= (int)$r['id'] ?>" <?= (int)$r['id'] === (int)$uRow['role_id'] ? 'selected' : '' ?>>
                                                            <?= e((string)$r['code']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="checkbox" name="is_active" value="1" <?= (int)$uRow['is_active'] === 1 ? 'checked' : '' ?> title="Kích hoạt">
                                                <button type="submit" class="btn btn-sm btn-outline-info">Lưu</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($user): ?>
                    <div class="glass-panel p-4">
                        <h3 class="h6 fw-bold mb-2">Quyền hiện tại của phiên đăng nhập (@<?= e($user->getUsername()) ?>)</h3>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($user->getRoleCode() === 'admin'): ?>
                                <span class="badge bg-info-subtle text-info border border-info-subtle">ALL PERMISSIONS (ADMIN)</span>
                            <?php else: ?>
                                <?php foreach ($user->getPermissions() as $perm): ?>
                                    <span class="badge bg-secondary-subtle text-light font-mono"><?= e((string)$perm) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($tab === 'students'): ?>
        <!-- LAB 02: STUDENTS & DATA PROTECTION -->
        <?php if (!$user): ?>
            <div class="glass-panel p-5 text-center">
                <h2 class="h4 fw-bold mb-2">Yêu cầu Xác thực Phiên (AuthMiddleware)</h2>
                <p class="text-secondary mb-3">Vui lòng đăng nhập để truy cập danh sách học viên, kiểm tra phân quyền và che dữ liệu cá nhân (PII).</p>
                <a href="?tab=auth" class="btn btn-glow">Đăng nhập ngay</a>
            </div>
        <?php else: ?>
            <?php $canViewFullPiiGlobal = $maskingService->canViewFullPii($user); ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="glass-panel p-4 mb-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <h2 class="h5 fw-bold mb-0">Danh sách Hồ sơ Học viên</h2>
                                <div class="small text-secondary">
                                    Chính sách hiển thị PII:
                                    <?php if ($canViewFullPiiGlobal): ?>
                                        <span class="text-success fw-semibold">Hiển thị đầy đủ (Role: <?= e($user->getRoleCode()) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-warning fw-semibold">Đang che SĐT / CCCD / Email (DataMaskingService)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <form method="GET" class="row g-2 mb-3">
                            <input type="hidden" name="tab" value="students">
                            <div class="col-md-5">
                                <input type="text" name="q" value="<?= e($searchKw) ?>" class="form-control form-control-sm" placeholder="Tìm theo mã SV, họ tên, email...">
                            </div>
                            <div class="col-md-4">
                                <select name="dept" class="form-select form-select-sm">
                                    <option value="0">-- Tất cả khoa --</option>
                                    <?php foreach ($departments as $d): ?>
                                        <option value="<?= (int)$d['id'] ?>" <?= $deptFilter === (int)$d['id'] ? 'selected' : '' ?>>
                                            <?= e((string)$d['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="submit" class="btn btn-sm btn-glow flex-grow-1">Tìm kiếm</button>
                                <a href="?tab=students" class="btn btn-sm btn-outline-secondary">Reset</a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-dark-custom table-hover align-middle">
                                <thead>
                                <tr>
                                    <th>Mã SV</th>
                                    <th>Họ tên &amp; Khoa</th>
                                    <th>Email</th>
                                    <th>SĐT / CCCD</th>
                                    <th>GPA</th>
                                    <th>Thao tác</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($studentsData['items'] as $stu): ?>
                                    <?php
                                    $unmaskThis = $maskingService->canViewFullPii($user, $stu);
                                    ?>
                                    <tr>
                                        <td class="font-mono small fw-semibold text-info"><?= e($stu->getStudentCode()) ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= e($stu->getFullName()) ?></div>
                                            <div class="small text-secondary"><?= e($stu->getDepartmentName()) ?> · <?= e($stu->getClassName()) ?></div>
                                        </td>
                                        <td class="small font-mono"><?= e($maskingService->maskEmail($stu->getEmail(), $unmaskThis)) ?></td>
                                        <td class="small font-mono">
                                            <div><?= e($maskingService->maskPhone($stu->getPhone(), $unmaskThis)) ?></div>
                                            <div class="text-secondary"><?= e($maskingService->maskIdCard($stu->getIdCard(), $unmaskThis)) ?></div>
                                        </td>
                                        <td><span class="badge bg-info-subtle text-info font-mono"><?= e(number_format($stu->getGpa(), 2)) ?></span></td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                <a href="?tab=students&inspect_student=<?= $stu->getId() ?>" class="btn btn-xs btn-sm btn-outline-info py-0 px-2">Chi tiết</a>
                                                <?php if ($user->hasAnyRole(['admin', 'manager'])): ?>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Xóa hồ sơ học viên này?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="delete_student">
                                                        <input type="hidden" name="id" value="<?= $stu->getId() ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Xóa</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div class="d-flex justify-content-between align-items-center mt-3 small text-secondary">
                            <span>Trang <?= (int)$studentsData['page'] ?> / <?= (int)$studentsData['total_pages'] ?> (Tổng <?= (int)$studentsData['total'] ?> hồ sơ)</span>
                            <div class="d-flex gap-1">
                                <?php for ($p = 1; $p <= (int)$studentsData['total_pages']; $p++): ?>
                                    <a href="?tab=students&q=<?= urlencode($searchKw) ?>&dept=<?= $deptFilter ?>&page=<?= $p ?>"
                                       class="btn btn-sm <?= $p === (int)$studentsData['page'] ? 'btn-glow' : 'btn-outline-secondary' ?>">
                                        <?= $p ?>
                                    </a>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($inspectStudentId > 0): ?>
                        <div class="glass-panel p-4">
                            <h3 class="h6 fw-bold mb-2">Kiểm tra Truy cập Hồ sơ (Anti-IDOR Check — ID #<?= $inspectStudentId ?>)</h3>
                            <?php if ($inspectedMessage): ?>
                                <div class="alert alert-danger mb-0 small"><?= e($inspectedMessage) ?></div>
                            <?php elseif ($inspectedStudent): ?>
                                <div class="row g-2 small">
                                    <div class="col-md-6"><strong>Mã SV:</strong> <span class="font-mono"><?= e($inspectedStudent->getStudentCode()) ?></span></div>
                                    <div class="col-md-6"><strong>Họ tên:</strong> <?= e($inspectedStudent->getFullName()) ?></div>
                                    <div class="col-md-6"><strong>Ngày sinh:</strong> <?= e($inspectedStudent->getDateOfBirth()) ?></div>
                                    <div class="col-md-6"><strong>Địa chỉ:</strong> <?= e($inspectedStudent->getAddress()) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-lg-4">
                    <div class="glass-panel p-4">
                        <h2 class="h5 fw-bold mb-3">Thêm Hồ sơ Học viên (StudentValidator)</h2>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="create_student">
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Mã học viên</label>
                                <input type="text" name="student_code" class="form-control form-control-sm" placeholder="SV2026099" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Họ và tên</label>
                                <input type="text" name="full_name" class="form-control form-control-sm" placeholder="Nguyễn Hoàng Phúc" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Email</label>
                                <input type="email" name="email" class="form-control form-control-sm" placeholder="phuc.nh@edulms.edu.vn" required>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Số điện thoại</label>
                                    <input type="text" name="phone" class="form-control form-control-sm" placeholder="0987654321" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary">CCCD / Định danh</label>
                                    <input type="text" name="id_card" class="form-control form-control-sm" placeholder="094205008899" required>
                                </div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Ngày sinh</label>
                                    <input type="date" name="date_of_birth" class="form-control form-control-sm" value="2005-06-15" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary">GPA (0.00 - 4.00)</label>
                                    <input type="number" step="0.01" min="0" max="4" name="gpa" class="form-control form-control-sm" value="3.50">
                                </div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Khoa</label>
                                    <select name="department_id" class="form-select form-select-sm">
                                        <?php foreach ($departments as $d): ?>
                                            <option value="<?= (int)$d['id'] ?>"><?= e((string)$d['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Lớp</label>
                                    <select name="class_id" class="form-select form-select-sm">
                                        <?php foreach ($classes as $c): ?>
                                            <option value="<?= (int)$c['id'] ?>"><?= e((string)$c['code']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-secondary">Địa chỉ</label>
                                <input type="text" name="address" class="form-control form-control-sm" placeholder="Sóc Trăng, Cần Thơ">
                            </div>
                            <button type="submit" class="btn btn-glow w-100 btn-sm py-2">Lưu hồ sơ học viên</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'courses'): ?>
        <!-- LAB 03: COURSES & ENROLLMENT -->
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="glass-panel p-4 mb-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h5 fw-bold mb-0">Danh mục Khóa học Đào tạo</h2>
                        <form method="GET" class="d-flex gap-2">
                            <input type="hidden" name="tab" value="courses">
                            <input type="text" name="q" value="<?= e($searchKw) ?>" class="form-control form-control-sm" placeholder="Tìm khóa học...">
                            <button type="submit" class="btn btn-sm btn-outline-info">Lọc</button>
                        </form>
                    </div>
                    <div class="row g-3">
                        <?php foreach ($courses as $course): ?>
                            <div class="col-md-6">
                                <div class="glass-card p-3 h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="badge bg-info-subtle text-info font-mono"><?= e($course->getCourseCode()) ?></span>
                                            <span class="small text-secondary"><?= $course->getCredits() ?> tín chỉ · <?= e($course->getSemester()) ?></span>
                                        </div>
                                        <h3 class="h6 fw-bold mb-1"><?= e($course->getTitle()) ?></h3>
                                        <p class="small text-secondary mb-2"><?= e($course->getDescription()) ?></p>
                                        <div class="small text-secondary mb-3">
                                            GV: <span class="text-light"><?= e($course->getInstructorName()) ?></span> ·
                                            Sĩ số: <span class="font-mono text-warning"><?= $course->getEnrolledCount() ?>/<?= $course->getMaxSeats() ?></span>
                                        </div>
                                    </div>
                                    <?php if ($user): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="enroll_course">
                                            <input type="hidden" name="course_id" value="<?= $course->getId() ?>">
                                            <button type="submit" class="btn btn-sm btn-glow w-100" <?= !$course->isOpen() ? 'disabled' : '' ?>>
                                                <?= $course->isOpen() ? 'Đăng ký khóa học (Transaction)' : 'Đã hết chỗ / Đóng' ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <a href="?tab=auth" class="btn btn-sm btn-outline-secondary w-100">Đăng nhập để đăng ký</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if ($user): ?>
                    <div class="glass-panel p-4">
                        <h3 class="h6 fw-bold mb-3">Danh sách Đăng ký Khóa học</h3>
                        <div class="table-responsive">
                            <table class="table table-dark-custom table-hover align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Mã MH</th>
                                    <th>Khóa học</th>
                                    <th>Học viên</th>
                                    <th>Thời gian</th>
                                    <th>Hủy</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($enrollments as $en): ?>
                                    <tr>
                                        <td class="font-mono small text-info"><?= e($en->getCourseCode()) ?></td>
                                        <td><?= e($en->getCourseTitle()) ?></td>
                                        <td class="small"><?= e($en->getStudentName()) ?></td>
                                        <td class="small text-secondary font-mono"><?= e($en->getEnrolledAt()) ?></td>
                                        <td>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="cancel_enrollment">
                                                <input type="hidden" name="enrollment_id" value="<?= $en->getId() ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Hủy</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-4">
                <?php if ($user && $user->hasAnyRole(['admin', 'manager', 'instructor'])): ?>
                    <div class="glass-panel p-4">
                        <h2 class="h5 fw-bold mb-3">Mở Khóa học Mới</h2>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="create_course">
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Mã khóa học</label>
                                <input type="text" name="course_code" class="form-control form-control-sm" placeholder="LAB502" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Tên khóa học</label>
                                <input type="text" name="title" class="form-control form-control-sm" placeholder="Kiểm thử Bảo mật OWASP ZAP" required>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Tín chỉ</label>
                                    <input type="number" name="credits" class="form-control form-control-sm" value="3" min="1" max="10">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Sĩ số tối đa</label>
                                    <input type="number" name="max_seats" class="form-control form-control-sm" value="35" min="5" max="200">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-secondary">Mô tả</label>
                                <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Nội dung môn học..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-glow w-100 btn-sm py-2">Tạo khóa học</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="glass-panel p-4">
                        <h3 class="h6 fw-bold mb-2">Kiểm soát Bảo mật Lab 03</h3>
                        <ul class="list-unstyled small text-secondary mb-0">
                            <li class="mb-2">• <strong>SQLi:</strong> 100% truy vấn dùng PDO Prepared Statements &amp; tham số ràng buộc.</li>
                            <li class="mb-2">• <strong>XSS:</strong> Mọi đầu ra HTML đều đi qua <code>htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')</code>.</li>
                            <li class="mb-2">• <strong>CSRF:</strong> Mọi POST đều kiểm tra <code>CsrfTokenService::verify()</code> với <code>hash_equals()</code>.</li>
                            <li>• <strong>IDOR:</strong> Hủy đăng ký kiểm tra quyền sở hữu <code>user_id</code> hoặc vai trò quản lý.</li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($tab === 'database'): ?>
        <!-- LAB 04: DATABASE, RESULTS & AUDIT LOG -->
        <div class="row g-4">
            <?php if ($user && $user->hasAnyRole(['admin', 'manager', 'instructor'])): ?>
                <div class="col-lg-4">
                    <div class="glass-panel p-4">
                        <h2 class="h5 fw-bold mb-3">Nhập / Cập nhật Điểm (ResultRepository)</h2>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="save_grade">
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Học viên</label>
                                <select name="student_id" class="form-select form-select-sm" required>
                                    <?php foreach ($allStudentsList as $sItem): ?>
                                        <option value="<?= $sItem->getId() ?>"><?= e($sItem->getStudentCode() . ' - ' . $sItem->getFullName()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Khóa học</label>
                                <select name="course_id" class="form-select form-select-sm" required>
                                    <?php foreach ($allCourses as $cItem): ?>
                                        <option value="<?= $cItem->getId() ?>"><?= e($cItem->getCourseCode() . ' - ' . $cItem->getTitle()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Giữa kỳ (40%)</label>
                                    <input type="number" step="0.1" min="0" max="10" name="midterm_score" class="form-control form-control-sm" value="8.0" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary">Cuối kỳ (60%)</label>
                                    <input type="number" step="0.1" min="0" max="10" name="final_score" class="form-control form-control-sm" value="8.5" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-glow w-100 btn-sm py-2">Lưu điểm &amp; Kích hoạt SQLite Trigger</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <div class="<?= ($user && $user->hasAnyRole(['admin', 'manager', 'instructor'])) ? 'col-lg-8' : 'col-12' ?>">
                <div class="glass-panel p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Bảng Kết quả Học tập</h2>
                    <div class="table-responsive">
                        <table class="table table-dark-custom table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th>Học viên</th>
                                <th>Khóa học</th>
                                <th>Giữa kỳ</th>
                                <th>Cuối kỳ</th>
                                <th>Tổng kết</th>
                                <th>Xếp loại</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($resultsList as $rItem): ?>
                                <tr>
                                    <td><span class="font-mono small text-info"><?= e((string)$rItem['student_code']) ?></span> · <?= e((string)$rItem['student_name']) ?></td>
                                    <td class="small"><?= e((string)$rItem['course_code']) ?> — <?= e((string)$rItem['course_title']) ?></td>
                                    <td class="font-mono"><?= e((string)$rItem['midterm_score']) ?></td>
                                    <td class="font-mono"><?= e((string)$rItem['final_score']) ?></td>
                                    <td class="font-mono fw-bold text-warning"><?= e((string)$rItem['total_score']) ?></td>
                                    <td><span class="badge bg-success-subtle text-success font-mono"><?= e((string)$rItem['grade_letter']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="glass-panel p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h5 fw-bold mb-0">Nhật ký Hệ thống &amp; Truy cập (AuditLog + SQLite Trigger)</h2>
                        <form method="GET" class="d-flex gap-2">
                            <input type="hidden" name="tab" value="database">
                            <input type="text" name="log_action" value="<?= e($logActionFilter) ?>" class="form-control form-control-sm" placeholder="Lọc action (vd: LOGIN, GRADE, TRIGGER)...">
                            <button type="submit" class="btn btn-sm btn-outline-info">Lọc</button>
                        </form>
                    </div>
                    <div class="table-responsive" style="max-height:420px;overflow-y:auto;">
                        <table class="table table-dark-custom table-hover align-middle small mb-0">
                            <thead>
                            <tr>
                                <th>Thời gian</th>
                                <th>Tác nhân</th>
                                <th>Hành động</th>
                                <th>Đối tượng</th>
                                <th>Chi tiết</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td class="font-mono text-secondary"><?= e($log->getCreatedAt()) ?></td>
                                    <td>
                                        <span class="font-mono fw-semibold"><?= e($log->getActorUsername()) ?></span>
                                        <span class="badge bg-dark border border-secondary-subtle"><?= e($log->getActorRole()) ?></span>
                                    </td>
                                    <td><span class="badge bg-info-subtle text-info font-mono"><?= e($log->getAction()) ?></span></td>
                                    <td class="font-mono"><?= e($log->getEntityType()) ?>#<?= e($log->getEntityId()) ?></td>
                                    <td class="font-mono text-secondary" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($log->getDetailsJson()) ?>">
                                        <?= e($log->getDetailsJson()) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($tab === 'deploy'): ?>
        <!-- LAB 05: DEPLOYMENT, BACKUP & HEALTH CHECK -->
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="glass-panel p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Kiểm tra Sức khỏe Hệ thống (HealthCheckService)</h2>
                    <ul class="list-group list-group-flush bg-transparent small">
                        <li class="list-group-item bg-transparent text-light border-secondary-subtle d-flex justify-content-between">
                            <span>PHP Version</span><span class="font-mono text-info"><?= e((string)$healthInfo['php_version']) ?></span>
                        </li>
                        <li class="list-group-item bg-transparent text-light border-secondary-subtle d-flex justify-content-between">
                            <span>SQLite Engine Version</span><span class="font-mono text-info"><?= e((string)$healthInfo['sqlite_version']) ?></span>
                        </li>
                        <li class="list-group-item bg-transparent text-light border-secondary-subtle d-flex justify-content-between">
                            <span>PDO SQLite Driver</span>
                            <span class="badge <?= $healthInfo['pdo_sqlite'] ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                <?= $healthInfo['pdo_sqlite'] ? 'ENABLED' : 'MISSING' ?>
                            </span>
                        </li>
                        <li class="list-group-item bg-transparent text-light border-secondary-subtle d-flex justify-content-between">
                            <span>Foreign Keys Enforcement</span>
                            <span class="badge <?= $healthInfo['foreign_keys'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                                <?= $healthInfo['foreign_keys'] ? 'PRAGMA foreign_keys = ON' : 'OFF' ?>
                            </span>
                        </li>
                        <li class="list-group-item bg-transparent text-light border-secondary-subtle d-flex justify-content-between">
                            <span>Thư mục storage/logs &amp; storage/backups</span>
                            <span class="font-mono text-success">
                                <?= ($healthInfo['log_dir_writable'] && $healthInfo['backup_dir_writable']) ? 'WRITABLE' : 'CHECK PERMS' ?>
                            </span>
                        </li>
                    </ul>
                </div>

                <div class="glass-panel p-4">
                    <h2 class="h5 fw-bold mb-2">Log Ứng dụng Gần nhất (Logger)</h2>
                    <pre class="p-3 rounded-3 small mb-0" style="background:#050811;color:#cbd5e1;max-height:240px;overflow:auto;"><?php
                    $recentLogLines = $logger->getRecentLines(25);
                    echo e(empty($recentLogLines) ? 'Chưa có log ứng dụng.' : implode("\n", $recentLogLines));
                    ?></pre>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="glass-panel p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h2 class="h5 fw-bold mb-0">Sao lưu &amp; Kiểm tra Toàn vẹn SQLite (BackupService)</h2>
                            <div class="small text-secondary">Sử dụng <code>VACUUM INTO</code> + <code>PRAGMA integrity_check</code></div>
                        </div>
                        <?php if ($user && $user->hasAnyRole(['admin', 'manager'])): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="action" value="trigger_backup">
                                <button type="submit" class="btn btn-sm btn-glow">Tạo bản sao lưu ngay</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-dark-custom align-middle small mb-0">
                            <thead>
                            <tr>
                                <th>Tên tệp Snapshot</th>
                                <th>Kích thước</th>
                                <th>Thời điểm</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($backupsList)): ?>
                                <tr><td colspan="3" class="text-secondary">Chưa có bản sao lưu nào trong <code>storage/backups/</code>.</td></tr>
                            <?php else: ?>
                                <?php foreach ($backupsList as $b): ?>
                                    <tr>
                                        <td class="font-mono text-info"><?= e((string)$b['name']) ?></td>
                                        <td class="font-mono"><?= e((string)$b['size_kb']) ?> KB</td>
                                        <td class="font-mono text-secondary"><?= e((string)$b['modified']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="glass-panel p-4">
                    <h3 class="h6 fw-bold mb-2">Hướng dẫn Chạy Local &amp; Deploy Ubuntu Server</h3>
                    <pre class="p-3 rounded-3 small mb-0" style="background:#050811;color:#93c5fd;overflow:auto;"># 1. Cài đặt dependencies &amp; chạy PHP built-in server (SQLite tự khởi tạo)
composer install
php -S localhost:8080 -t public

# 2. Trên Ubuntu Server 24.04 LTS (Apache DocumentRoot -> .../public)
sudo apt update && sudo apt install -y apache2 php8.3 php8.3-sqlite3 php8.3-mbstring composer
sudo chown -R www-data:www-data /var/www/edulms-oop
sudo chmod -R 750 /var/www/edulms-oop
sudo chmod -R 770 /var/www/edulms-oop/storage</pre>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function fillDemo(username) {
    const loginEl = document.getElementById('loginInput');
    const passEl = document.getElementById('passwordInput');
    if (loginEl && passEl) {
        loginEl.value = username;
        passEl.value = 'Password@123';
        loginEl.focus();
    }
}
</script>
</body>
</html>
