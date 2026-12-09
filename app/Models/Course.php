<?php
declare(strict_types=1);

namespace App\Models;

class Course
{
    public function __construct(
        private int $id,
        private string $courseCode,
        private string $title,
        private string $description,
        private int $credits,
        private int $maxSeats,
        private int $enrolledCount,
        private string $instructorName,
        private string $semester,
        private string $status = 'open'
    ) {}

    public function getId(): int { return $this->id; }
    public function getCourseCode(): string { return $this->courseCode; }
    public function getTitle(): string { return $this->title; }
    public function getDescription(): string { return $this->description; }
    public function getCredits(): int { return $this->credits; }
    public function getMaxSeats(): int { return $this->maxSeats; }
    public function getEnrolledCount(): int { return $this->enrolledCount; }
    public function getInstructorName(): string { return $this->instructorName; }
    public function getSemester(): string { return $this->semester; }
    public function getStatus(): string { return $this->status; }

    public function availableSeats(): int
    {
        return max(0, $this->maxSeats - $this->enrolledCount);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && $this->availableSeats() > 0;
    }
}
