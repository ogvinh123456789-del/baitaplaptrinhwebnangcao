<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Repositories\CourseRepository;
use App\Services\AuditService;
use App\Services\CsrfTokenService;
use App\Services\EnrollmentService;

class EnrollmentController
{
    public function __construct(
        private EnrollmentService $enrollmentService,
        private CourseRepository $courseRepo,
        private AuditService $auditService,
        private CsrfTokenService $csrf
    ) {}

    public function handlePost(User $actor, string $action, array $post): array
    {
        if (!$this->csrf->verify($post['csrf_token'] ?? null)) {
            return ['type' => 'danger', 'message' => 'CSRF token không hợp lệ khi thao tác khóa học.'];
        }

        if ($action === 'enroll_course') {
            $courseId = (int)($post['course_id'] ?? 0);
            $res = $this->enrollmentService->enrollCourse($actor, $courseId);
            return ['type' => $res['ok'] ? 'success' : 'warning', 'message' => $res['message']];
        }

        if ($action === 'cancel_enrollment') {
            $enrollmentId = (int)($post['enrollment_id'] ?? 0);
            $res = $this->enrollmentService->cancelEnrollment($actor, $enrollmentId);
            return ['type' => $res['ok'] ? 'success' : 'warning', 'message' => $res['message']];
        }

        if ($action === 'create_course') {
            if (!$actor->hasAnyRole(['admin', 'manager', 'instructor'])) {
                return ['type' => 'danger', 'message' => 'Bạn không có quyền tạo khóa học mới.'];
            }
            $code = strtoupper(trim((string)($post['course_code'] ?? '')));
            $title = trim((string)($post['title'] ?? ''));
            if ($code === '' || $title === '') {
                return ['type' => 'danger', 'message' => 'Vui lòng nhập mã khóa học và tên khóa học.'];
            }
            $id = $this->courseRepo->createCourse([
                'course_code' => $code,
                'title' => $title,
                'description' => trim((string)($post['description'] ?? 'Khóa học đào tạo trực tuyến.')),
                'credits' => max(1, min(10, (int)($post['credits'] ?? 3))),
                'max_seats' => max(5, min(200, (int)($post['max_seats'] ?? 40))),
                'instructor_name' => trim((string)($post['instructor_name'] ?? $actor->getFullName())),
                'semester' => trim((string)($post['semester'] ?? 'HK1-2026')),
                'status' => 'open',
            ]);
            $this->auditService->record($actor, 'COURSE_CREATED', 'course', (string)$id, ['course_code' => $code]);
            return ['type' => 'success', 'message' => "Đã mở khóa học mới {$code} - {$title}."];
        }

        return ['type' => 'warning', 'message' => 'Hành động khóa học không hợp lệ.'];
    }
}
