<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

class ResultRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'results');
    }

    public function upsertGrade(int $studentId, int $courseId, float $midterm, float $final): array
    {
        $total = round($midterm * 0.4 + $final * 0.6, 2);
        $gradeLetter = match (true) {
            $total >= 9.0 => 'A+',
            $total >= 8.5 => 'A',
            $total >= 7.8 => 'B+',
            $total >= 7.0 => 'B',
            $total >= 6.5 => 'C+',
            $total >= 5.5 => 'C',
            $total >= 4.0 => 'D',
            default => 'F',
        };
        $passed = $total >= 4.0 ? 1 : 0;

        $stmt = $this->db->prepare("
            INSERT INTO results (student_id, course_id, midterm_score, final_score, total_score, grade_letter, passed)
            VALUES (:student_id, :course_id, :midterm, :final, :total, :grade_letter, :passed)
            ON CONFLICT(student_id, course_id) DO UPDATE SET
                midterm_score = excluded.midterm_score,
                final_score = excluded.final_score,
                total_score = excluded.total_score,
                grade_letter = excluded.grade_letter,
                passed = excluded.passed,
                updated_at = datetime('now', 'localtime')
        ");
        $stmt->execute([
            ':student_id' => $studentId,
            ':course_id' => $courseId,
            ':midterm' => $midterm,
            ':final' => $final,
            ':total' => $total,
            ':grade_letter' => $gradeLetter,
            ':passed' => $passed,
        ]);

        // Also update student average GPA across their results
        $avgStmt = $this->db->prepare("
            SELECT AVG(
                CASE
                    WHEN total_score >= 8.5 THEN 4.0
                    WHEN total_score >= 7.0 THEN 3.0
                    WHEN total_score >= 5.5 THEN 2.0
                    WHEN total_score >= 4.0 THEN 1.0
                    ELSE 0.0
                END
            ) AS gpa4
            FROM results WHERE student_id = :student_id
        ");
        $avgStmt->execute([':student_id' => $studentId]);
        $gpa4 = round((float)($avgStmt->fetch()['gpa4'] ?? 0.0), 2);

        $updStu = $this->db->prepare("UPDATE students SET gpa = :gpa WHERE id = :id");
        $updStu->execute([':gpa' => $gpa4, ':id' => $studentId]);

        return ['total' => $total, 'grade_letter' => $gradeLetter, 'passed' => $passed, 'gpa4' => $gpa4];
    }

    public function getAllWithDetails(): array
    {
        return $this->db->query("
            SELECT r.*, s.student_code, s.full_name AS student_name, c.course_code, c.title AS course_title
            FROM results r
            INNER JOIN students s ON s.id = r.student_id
            INNER JOIN courses c ON c.id = r.course_id
            ORDER BY r.id DESC
        ")->fetchAll();
    }
}
