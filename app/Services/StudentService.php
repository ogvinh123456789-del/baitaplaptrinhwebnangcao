<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repositories\StudentRepository;
use App\Validators\StudentValidator;

class StudentService
{
    public function __construct(
        private StudentRepository $studentRepo,
        private StudentValidator $validator,
        private AuditService $auditService
    ) {}

    public function listStudents(User $actor, string $keyword = '', int $departmentId = 0, int $page = 1): array
    {
        $result = $this->studentRepo->searchPaginated($keyword, $departmentId, $page, 6);
        $this->auditService->record($actor, 'STUDENT_LIST_VIEWED', 'student', 'list', [
            'keyword' => $keyword,
            'department_id' => $departmentId,
            'page' => $page,
        ]);
        return $result;
    }

    public function getStudentDetail(User $actor, int $id): array
    {
        $student = $this->studentRepo->findModelById($id);
        if (!$student) {
            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ học viên.'];
        }

        // Anti-IDOR check: student role can only view their own profile matching email
        if ($actor->getRoleCode() === 'student' && mb_strtolower($actor->getEmail()) !== mb_strtolower($student->getEmail())) {
            $this->auditService->record($actor, 'IDOR_BLOCKED', 'student', (string)$id, ['attempted_email' => $student->getEmail()]);
            return ['ok' => false, 'message' => 'Bạn không có quyền truy cập hồ sơ của học viên khác (IDOR Protected).'];
        }

        $this->auditService->record($actor, 'STUDENT_DETAIL_VIEWED', 'student', (string)$id, ['code' => $student->getStudentCode()]);
        return ['ok' => true, 'student' => $student];
    }

    public function createStudent(User $actor, array $input): array
    {
        $errors = $this->validator->validate($input);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Dữ liệu hồ sơ học viên chưa hợp lệ.'];
        }

        $id = $this->studentRepo->create($input);
        $this->auditService->record($actor, 'STUDENT_CREATED', 'student', (string)$id, [
            'student_code' => $input['student_code'],
            'full_name' => $input['full_name'],
        ]);
        return ['ok' => true, 'id' => $id, 'message' => 'Đã thêm hồ sơ học viên thành công.'];
    }

    public function updateStudent(User $actor, int $id, array $input): array
    {
        $existing = $this->studentRepo->findModelById($id);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Hồ sơ học viên không tồn tại.'];
        }

        $errors = $this->validator->validate($input);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Dữ liệu cập nhật chưa hợp lệ.'];
        }

        $this->studentRepo->update($id, $input);
        $this->auditService->record($actor, 'STUDENT_UPDATED', 'student', (string)$id, [
            'student_code' => $input['student_code'],
            'gpa' => $input['gpa'],
        ]);
        return ['ok' => true, 'message' => 'Đã cập nhật hồ sơ học viên thành công.'];
    }

    public function deleteStudent(User $actor, int $id): array
    {
        $existing = $this->studentRepo->findModelById($id);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Hồ sơ không tồn tại.'];
        }
        $this->studentRepo->deleteById($id);
        $this->auditService->record($actor, 'STUDENT_DELETED', 'student', (string)$id, [
            'student_code' => $existing->getStudentCode(),
        ]);
        return ['ok' => true, 'message' => 'Đã xóa hồ sơ học viên.'];
    }
}
