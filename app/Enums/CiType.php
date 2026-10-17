<?php
declare(strict_types=1);

namespace App\Enums;

enum CiType: string
{
    case SERVER        = 'server';
    case WORKSTATION   = 'workstation';
    case NETWORK       = 'network';
    case SOFTWARE      = 'software';
    case CLOUD_SERVICE = 'cloud_service';
    case DATABASE      = 'database';

    public function label(): string
    {
        return match ($this) {
            self::SERVER        => 'Server (Physisch / Virtuell)',
            self::WORKSTATION   => 'Arbeitsplatzrechner / Laptop',
            self::NETWORK       => 'Netzwerkkomponente (Switch, Router, FW)',
            self::SOFTWARE      => 'Software / Applikation',
            self::CLOUD_SERVICE => 'Cloud-Dienst / SaaS',
            self::DATABASE      => 'Datenbank-Instanz',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::SERVER        => '🖥️',
            self::WORKSTATION   => '💻',
            self::NETWORK       => '🌐',
            self::SOFTWARE      => '📦',
            self::CLOUD_SERVICE => '☁️',
            self::DATABASE      => '🗄️',
        };
    }
}
