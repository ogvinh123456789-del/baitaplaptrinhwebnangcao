<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Enrollment;
use PDO;

class EnrollmentRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'enrollments');
    }

    public function findByUserAndCourse(int $userId, int $courseId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM enrollments
            WHERE user_id = :user_id AND course_id = :course_id AND status = 'enrolled'
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId, ':course_id' => $courseId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createEnrollment(int $userId, ?int $studentId, int $courseId): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO enrollments (user_id, student_id, course_id, status)
            VALUES (:user_id, :student_id, :course_id, 'enrolled')
            ON CONFLICT(user_id, course_id) DO UPDATE SET
                status = 'enrolled',
                enrolled_at = datetime('now', 'localtime')
        ");
        $stmt->execute([
            ':user_id' => $userId,
            ':student_id' => $studentId,
            ':course_id' => $courseId,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function cancelEnrollmentByIdAndUser(int $enrollmentId, int $userId, bool $isStaff = false): bool
    {
        if ($isStaff) {
            $stmt = $this->db->prepare("DELETE FROM enrollments WHERE id = :id");
            $stmt->execute([':id' => $enrollmentId]);
        } else {
            $stmt = $this->db->prepare("DELETE FROM enrollments WHERE id = :id AND user_id = :user_id");
            $stmt->execute([':id' => $enrollmentId, ':user_id' => $userId]);
        }
        return $stmt->rowCount() > 0;
    }

    public function getEnrollmentsForUserOrAll(int $userId, bool $isStaff): array
    {
        if ($isStaff) {
            $sql = "
                SELECT e.*, c.title AS course_title, c.course_code, c.credits, u.full_name AS student_name
                FROM enrollments e
                INNER JOIN courses c ON c.id = e.course_id
                INNER JOIN users u ON u.id = e.user_id
                ORDER BY e.id DESC
            ";
            $rows = $this->db->query($sql)->fetchAll();
        } else {
            $stmt = $this->db->prepare("
                SELECT e.*, c.title AS course_title, c.course_code, c.credits, u.full_name AS student_name
                FROM enrollments e
                INNER JOIN courses c ON c.id = e.course_id
                INNER JOIN users u ON u.id = e.user_id
                WHERE e.user_id = :user_id
                ORDER BY e.id DESC
            ");
            $stmt->execute([':user_id' => $userId]);
            $rows = $stmt->fetchAll();
        }

        $models = [];
        foreach ($rows as $row) {
            $models[] = new Enrollment(
                (int)$row['id'],
                (int)$row['user_id'],
                (int)$row['course_id'],
                (string)$row['status'],
                (string)$row['enrolled_at'],
                (string)$row['course_title'],
                (string)$row['course_code'],
                (int)$row['credits'],
                (string)$row['student_name']
            );
        }
        return $models;
    }
}
