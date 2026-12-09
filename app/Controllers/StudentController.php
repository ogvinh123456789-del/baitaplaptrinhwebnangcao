<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Services\CsrfTokenService;
use App\Services\StudentService;

class StudentController
{
    public function __construct(
        private StudentService $studentService,
        private CsrfTokenService $csrf
    ) {}

    public function handlePost(User $actor, string $action, array $post): array
    {
        if (!$this->csrf->verify($post['csrf_token'] ?? null)) {
            return ['type' => 'danger', 'message' => 'CSRF token không hợp lệ cho thao tác quản lý học viên.'];
        }

        if ($action === 'create_student') {
            if (!$actor->hasPermission('student.create') && !$actor->hasAnyRole(['admin', 'manager'])) {
                return ['type' => 'danger', 'message' => 'Bạn không có quyền thêm hồ sơ học viên.'];
            }
            $res = $this->studentService->createStudent($actor, $post);
            return ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message'], 'errors' => $res['errors'] ?? []];
        }

        if ($action === 'update_student') {
            if (!$actor->hasPermission('student.update') && !$actor->hasAnyRole(['admin', 'manager'])) {
                return ['type' => 'danger', 'message' => 'Bạn không có quyền cập nhật hồ sơ học viên.'];
            }
            $id = (int)($post['id'] ?? 0);
            $res = $this->studentService->updateStudent($actor, $id, $post);
            return ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message'], 'errors' => $res['errors'] ?? []];
        }

        if ($action === 'delete_student') {
            if (!$actor->hasPermission('student.delete') && !$actor->hasAnyRole(['admin'])) {
                return ['type' => 'danger', 'message' => 'Chỉ Quản trị viên (Admin) mới có quyền xóa hồ sơ học viên.'];
            }
            $id = (int)($post['id'] ?? 0);
            $res = $this->studentService->deleteStudent($actor, $id);
            return ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message']];
        }

        return ['type' => 'warning', 'message' => 'Hành động học viên không hợp lệ.'];
    }
}
