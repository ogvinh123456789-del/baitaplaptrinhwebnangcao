<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\User;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\StudentRepository;
use Throwable;

class EnrollmentService
{
    public function __construct(
        private Database $db,
        private CourseRepository $courseRepo,
        private EnrollmentRepository $enrollmentRepo,
        private StudentRepository $studentRepo,
        private AuditService $auditService
    ) {}

    public function enrollCourse(User $user, int $courseId): array
    {
        $course = $this->courseRepo->findModelById($courseId);
        if (!$course) {
            return ['ok' => false, 'message' => 'Khóa học không tồn tại.'];
        }
        if (!$course->isOpen()) {
            return ['ok' => false, 'message' => 'Khóa học đã đóng đăng ký hoặc đã hết chỗ.'];
        }

        $existing = $this->enrollmentRepo->findByUserAndCourse($user->getId(), $courseId);
        if ($existing) {
            return ['ok' => false, 'message' => 'Bạn đã đăng ký khóa học này rồi (không cho phép đăng ký trùng).'];
        }

        $student = $this->studentRepo->findByEmail($user->getEmail());
        $studentId = $student?->getId();

        $this->db->beginTransaction();
        try {
            $incremented = $this->courseRepo->incrementEnrolled($courseId);
            if (!$incremented) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Không thể giữ chỗ khóa học (hết sĩ số).'];
            }

            $enrollId = $this->enrollmentRepo->createEnrollment($user->getId(), $studentId, $courseId);
            $this->db->commit();

            $this->auditService->record($user, 'COURSE_ENROLLED', 'enrollment', (string)$enrollId, [
                'course_id' => $courseId,
                'course_code' => $course->getCourseCode(),
            ]);

            return ['ok' => true, 'message' => "Đăng ký thành công khóa học {$course->getCourseCode()} - {$course->getTitle()}."];
        } catch (Throwable $e) {
            $this->db->rollBack();
            return ['ok' => false, 'message' => 'Giao dịch đăng ký thất bại và đã được rollback an toàn.'];
        }
    }

    public function cancelEnrollment(User $user, int $enrollmentId): array
    {
        $row = $this->enrollmentRepo->findRowById($enrollmentId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Bản ghi đăng ký không tồn tại.'];
        }

        $isStaff = $user->hasAnyRole(['admin', 'manager']);
        if ((int)$row['user_id'] !== $user->getId() && !$isStaff) {
            $this->auditService->record($user, 'ENROLLMENT_IDOR_BLOCKED', 'enrollment', (string)$enrollmentId, []);
            return ['ok' => false, 'message' => 'Bạn không có quyền hủy đăng ký của người dùng khác.'];
        }

        $courseId = (int)$row['course_id'];
        $this->db->beginTransaction();
        try {
            $deleted = $this->enrollmentRepo->cancelEnrollmentByIdAndUser($enrollmentId, $user->getId(), $isStaff);
            if (!$deleted) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Không thể hủy đăng ký.'];
            }
            $this->courseRepo->decrementEnrolled($courseId);
            $this->db->commit();

            $this->auditService->record($user, 'COURSE_UNENROLLED', 'enrollment', (string)$enrollmentId, [
                'course_id' => $courseId,
            ]);

            return ['ok' => true, 'message' => 'Đã hủy đăng ký khóa học và hoàn lại sĩ số.'];
        } catch (Throwable $e) {
            $this->db->rollBack();
            return ['ok' => false, 'message' => 'Lỗi khi hủy đăng ký; giao dịch đã được hoàn tác.'];
        }
    }
}
