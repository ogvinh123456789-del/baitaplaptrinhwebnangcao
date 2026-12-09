<?php
declare(strict_types=1);

namespace App\Models;

class Role
{
    public function __construct(
        private int $id,
        private string $code,
        private string $name,
        private string $description = ''
    ) {}

    public function getId(): int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
}
