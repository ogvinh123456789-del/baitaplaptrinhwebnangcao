<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Course;
use PDO;

class CourseRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'courses');
    }

    public function findAllModels(string $keyword = ''): array
    {
        if ($keyword !== '') {
            $stmt = $this->db->prepare("
                SELECT * FROM courses
                WHERE course_code LIKE :kw OR title LIKE :kw OR instructor_name LIKE :kw
                ORDER BY id ASC
            ");
            $stmt->execute([':kw' => '%' . $keyword . '%']);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $this->db->query("SELECT * FROM courses ORDER BY id ASC")->fetchAll();
        }

        $list = [];
        foreach ($rows as $row) {
            $list[] = new Course(
                (int)$row['id'],
                (string)$row['course_code'],
                (string)$row['title'],
                (string)($row['description'] ?? ''),
                (int)$row['credits'],
                (int)$row['max_seats'],
                (int)$row['enrolled_count'],
                (string)($row['instructor_name'] ?? ''),
                (string)($row['semester'] ?? 'HK1-2026'),
                (string)($row['status'] ?? 'open')
            );
        }
        return $list;
    }

    public function findModelById(int $id): ?Course
    {
        $row = $this->findRowById($id);
        if (!$row) {
            return null;
        }
        return new Course(
            (int)$row['id'],
            (string)$row['course_code'],
            (string)$row['title'],
            (string)($row['description'] ?? ''),
            (int)$row['credits'],
            (int)$row['max_seats'],
            (int)$row['enrolled_count'],
            (string)($row['instructor_name'] ?? ''),
            (string)($row['semester'] ?? 'HK1-2026'),
            (string)($row['status'] ?? 'open')
        );
    }

    public function createCourse(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO courses (course_code, title, description, credits, max_seats, enrolled_count, instructor_name, semester, status)
            VALUES (:course_code, :title, :description, :credits, :max_seats, 0, :instructor_name, :semester, :status)
        ");
        $stmt->execute([
            ':course_code' => $data['course_code'],
            ':title' => $data['title'],
            ':description' => $data['description'] ?? '',
            ':credits' => (int)$data['credits'],
            ':max_seats' => (int)$data['max_seats'],
            ':instructor_name' => $data['instructor_name'] ?? '',
            ':semester' => $data['semester'] ?? 'HK1-2026',
            ':status' => $data['status'] ?? 'open',
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function incrementEnrolled(int $courseId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE courses
            SET enrolled_count = enrolled_count + 1
            WHERE id = :id AND enrolled_count < max_seats AND status = 'open'
        ");
        $stmt->execute([':id' => $courseId]);
        return $stmt->rowCount() > 0;
    }

    public function decrementEnrolled(int $courseId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE courses
            SET enrolled_count = MAX(0, enrolled_count - 1)
            WHERE id = :id
        ");
        return $stmt->execute([':id' => $courseId]);
    }
}
