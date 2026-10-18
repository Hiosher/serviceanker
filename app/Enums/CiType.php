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
            self::SERVER        => 'Server',
            self::WORKSTATION   => 'Arbeitsplatzrechner',
            self::NETWORK       => 'Netzwerkkomponente',
            self::SOFTWARE      => 'Software',
            self::CLOUD_SERVICE => 'Cloud-Dienst',
            self::DATABASE      => 'Datenbank',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::SERVER        => \App\Core\View::svgIcon('server'),
            self::WORKSTATION   => \App\Core\View::svgIcon('workstation'),
            self::NETWORK       => \App\Core\View::svgIcon('network'),
            self::SOFTWARE      => \App\Core\View::svgIcon('package'),
            self::CLOUD_SERVICE => \App\Core\View::svgIcon('cloud'),
            self::DATABASE      => \App\Core\View::svgIcon('database'),
        };
    }

    public function svg(): string
    {
        return $this->icon();
    }
}
