<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Student;
use App\Models\User;

class DataMaskingService
{
    public function canViewFullPii(?User $viewer, ?Student $targetStudent = null): bool
    {
        if ($viewer === null) {
            return false;
        }
        if ($viewer->hasPermission('student.view_pii') || $viewer->hasAnyRole(['admin', 'manager'])) {
            return true;
        }
        if ($targetStudent !== null && $viewer->getRoleCode() === 'student') {
            return mb_strtolower($viewer->getEmail()) === mb_strtolower($targetStudent->getEmail());
        }
        return false;
    }

    public function maskPhone(string $phone, bool $unmasked): string
    {
        if ($unmasked || strlen($phone) < 6) {
            return $phone;
        }
        return substr($phone, 0, 3) . '****' . substr($phone, -2);
    }

    public function maskIdCard(string $idCard, bool $unmasked): string
    {
        if ($unmasked || strlen($idCard) < 6) {
            return $idCard;
        }
        return substr($idCard, 0, 3) . '******' . substr($idCard, -3);
    }

    public function maskEmail(string $email, bool $unmasked): string
    {
        if ($unmasked || !str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        $prefix = mb_substr($local, 0, 2);
        return $prefix . '***@' . $domain;
    }
}
