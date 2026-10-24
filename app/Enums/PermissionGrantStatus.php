<?php
declare(strict_types=1);

namespace App\Enums;

enum PermissionGrantStatus: string
{
    case PENDING  = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case REVOKED  = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::PENDING  => 'Ausstehend (Vier-Augen-Prüfung)',
            self::APPROVED => 'Genehmigt',
            self::REJECTED => 'Abgelehnt',
            self::REVOKED  => 'Widerrufen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING  => 'badge-warning',
            self::APPROVED => 'badge-success',
            self::REJECTED => 'badge-danger',
            self::REVOKED  => 'badge-neutral',
        };
    }
}
