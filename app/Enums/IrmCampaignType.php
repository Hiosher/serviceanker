<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmCampaignType: string
{
    case SOLL_SOLL = 'soll_soll';
    case SOLL_IST  = 'soll_ist';

    public function label(): string
    {
        return match ($this) {
            self::SOLL_SOLL => 'Soll-Soll Rezertifizierung (Interne Dokumentation)',
            self::SOLL_IST  => 'Soll-Ist Rezertifizierung (Abgleich Zielsystem-Export)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::SOLL_SOLL => 'Soll-Soll',
            self::SOLL_IST  => 'Soll-Ist',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SOLL_SOLL => 'badge-neutral',
            self::SOLL_IST  => 'badge-primary',
        };
    }
}
