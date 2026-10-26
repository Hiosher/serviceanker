<?php
declare(strict_types=1);

namespace App\Enums;

enum ModuleRequestStatus: string
{
    case PENDING  = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PENDING  => 'Ausstehend (Vier-Augen-Prüfung)',
            self::APPROVED => 'Genehmigt',
            self::REJECTED => 'Abgelehnt',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING  => 'badge-warning',
            self::APPROVED => 'badge-success',
            self::REJECTED => 'badge-danger',
        };
    }
}
