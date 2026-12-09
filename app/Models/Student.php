<?php
declare(strict_types=1);

namespace App\Models;

class Student
{
    public function __construct(
        private int $id,
        private string $studentCode,
        private string $fullName,
        private string $email,
        private string $phone,
        private string $idCard,
        private string $dateOfBirth,
        private string $address,
        private int $classId,
        private int $departmentId,
        private float $gpa = 0.0,
        private string $status = 'active',
        private string $className = '',
        private string $departmentName = ''
    ) {}

    public function getId(): int { return $this->id; }
    public function getStudentCode(): string { return $this->studentCode; }
    public function getFullName(): string { return $this->fullName; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): string { return $this->phone; }
    public function getIdCard(): string { return $this->idCard; }
    public function getDateOfBirth(): string { return $this->dateOfBirth; }
    public function getAddress(): string { return $this->address; }
    public function getClassId(): int { return $this->classId; }
    public function getDepartmentId(): int { return $this->departmentId; }
    public function getGpa(): float { return $this->gpa; }
    public function getStatus(): string { return $this->status; }
    public function getClassName(): string { return $this->className; }
    public function getDepartmentName(): string { return $this->departmentName; }
}
