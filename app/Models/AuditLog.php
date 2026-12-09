<?php
declare(strict_types=1);

namespace App\Models;

class AuditLog
{
    public function __construct(
        private int $id,
        private ?int $actorUserId,
        private string $actorUsername,
        private string $actorRole,
        private string $action,
        private string $entityType,
        private string $entityId,
        private string $detailsJson,
        private string $ipAddress,
        private string $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getActorUserId(): ?int { return $this->actorUserId; }
    public function getActorUsername(): string { return $this->actorUsername; }
    public function getActorRole(): string { return $this->actorRole; }
    public function getAction(): string { return $this->action; }
    public function getEntityType(): string { return $this->entityType; }
    public function getEntityId(): string { return $this->entityId; }
    public function getDetailsJson(): string { return $this->detailsJson; }
    public function getIpAddress(): string { return $this->ipAddress; }
    public function getCreatedAt(): string { return $this->createdAt; }
}
