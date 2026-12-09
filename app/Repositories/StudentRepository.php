<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Student;
use PDO;

class StudentRepository extends BaseRepository
{
    public function __construct(PDO $db)
    {
        parent::__construct($db, 'students');
    }

    public function searchPaginated(string $keyword = '', int $departmentId = 0, int $page = 1, int $perPage = 6): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];

        if ($keyword !== '') {
            $where[] = '(s.student_code LIKE :kw OR s.full_name LIKE :kw OR s.email LIKE :kw)';
            $params[':kw'] = '%' . $keyword . '%';
        }
        if ($departmentId > 0) {
            $where[] = 's.department_id = :dept_id';
            $params[':dept_id'] = $departmentId;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) AS cnt FROM students s WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)($countStmt->fetch()['cnt'] ?? 0);

        $sql = "
            SELECT s.*, c.name AS class_name, d.name AS department_name
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE {$whereSql}
            ORDER BY s.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $models = [];
        foreach ($stmt->fetchAll() as $row) {
            $models[] = $this->mapRowToModel($row);
        }

        return [
            'items' => $models,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public function findModelById(int $id): ?Student
    {
        $stmt = $this->db->prepare("
            SELECT s.*, c.name AS class_name, d.name AS department_name
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE s.id = :id LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->mapRowToModel($row) : null;
    }

    public function findByEmail(string $email): ?Student
    {
        $stmt = $this->db->prepare("
            SELECT s.*, c.name AS class_name, d.name AS department_name
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE s.email = :email LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        return $row ? $this->mapRowToModel($row) : null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO students (
                student_code, full_name, email, phone, id_card, date_of_birth,
                address, class_id, department_id, gpa, status
            ) VALUES (
                :student_code, :full_name, :email, :phone, :id_card, :date_of_birth,
                :address, :class_id, :department_id, :gpa, :status
            )
        ");
        $stmt->execute([
            ':student_code' => $data['student_code'],
            ':full_name' => $data['full_name'],
            ':email' => $data['email'],
            ':phone' => $data['phone'],
            ':id_card' => $data['id_card'],
            ':date_of_birth' => $data['date_of_birth'],
            ':address' => $data['address'] ?? '',
            ':class_id' => (int)$data['class_id'],
            ':department_id' => (int)$data['department_id'],
            ':gpa' => (float)($data['gpa'] ?? 0.0),
            ':status' => $data['status'] ?? 'active',
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare("
            UPDATE students SET
                student_code = :student_code,
                full_name = :full_name,
                email = :email,
                phone = :phone,
                id_card = :id_card,
                date_of_birth = :date_of_birth,
                address = :address,
                class_id = :class_id,
                department_id = :department_id,
                gpa = :gpa,
                status = :status,
                updated_at = datetime('now', 'localtime')
            WHERE id = :id
        ");
        return $stmt->execute([
            ':id' => $id,
            ':student_code' => $data['student_code'],
            ':full_name' => $data['full_name'],
            ':email' => $data['email'],
            ':phone' => $data['phone'],
            ':id_card' => $data['id_card'],
            ':date_of_birth' => $data['date_of_birth'],
            ':address' => $data['address'] ?? '',
            ':class_id' => (int)$data['class_id'],
            ':department_id' => (int)$data['department_id'],
            ':gpa' => (float)($data['gpa'] ?? 0.0),
            ':status' => $data['status'] ?? 'active',
        ]);
    }

    public function deleteById(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM students WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    public function getDepartments(): array
    {
        return $this->db->query("SELECT * FROM departments ORDER BY id ASC")->fetchAll();
    }

    public function getClasses(): array
    {
        return $this->db->query("SELECT * FROM classes ORDER BY id ASC")->fetchAll();
    }

    private function mapRowToModel(array $row): Student
    {
        return new Student(
            (int)$row['id'],
            (string)$row['student_code'],
            (string)$row['full_name'],
            (string)$row['email'],
            (string)$row['phone'],
            (string)$row['id_card'],
            (string)$row['date_of_birth'],
            (string)($row['address'] ?? ''),
            (int)$row['class_id'],
            (int)$row['department_id'],
            (float)($row['gpa'] ?? 0.0),
            (string)($row['status'] ?? 'active'),
            (string)($row['class_name'] ?? ''),
            (string)($row['department_name'] ?? '')
        );
    }
}
