<?php
declare(strict_types=1);

namespace App\Models;

class Enrollment
{
    public function __construct(
        private int $id,
        private int $userId,
        private int $courseId,
        private string $status,
        private string $enrolledAt,
        private string $courseTitle = '',
        private string $courseCode = '',
        private int $credits = 3,
        private string $studentName = ''
    ) {}

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getCourseId(): int { return $this->courseId; }
    public function getStatus(): string { return $this->status; }
    public function getEnrolledAt(): string { return $this->enrolledAt; }
    public function getCourseTitle(): string { return $this->courseTitle; }
    public function getCourseCode(): string { return $this->courseCode; }
    public function getCredits(): int { return $this->credits; }
    public function getStudentName(): string { return $this->studentName; }
}
