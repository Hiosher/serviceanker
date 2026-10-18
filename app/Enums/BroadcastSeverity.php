<?php
declare(strict_types=1);

namespace App\Enums;

enum BroadcastSeverity: string
{
    case INFO     = 'info';
    case WARNING  = 'warning';
    case CRITICAL = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::INFO     => 'Information',
            self::WARNING  => 'Warnung',
            self::CRITICAL => 'Kritisch (Großstörung)',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::INFO     => 'badge-info',
            self::WARNING  => 'badge-warning',
            self::CRITICAL => 'badge-danger',
        };
    }

    public function alertClass(): string
    {
        return match ($this) {
            self::INFO     => 'alert-info',
            self::WARNING  => 'alert-warning',
            self::CRITICAL => 'alert-error',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::INFO     => \App\Core\View::svgIcon('info'),
            self::WARNING  => \App\Core\View::svgIcon('warning'),
            self::CRITICAL => \App\Core\View::svgIcon('critical'),
        };
    }

    public function svg(): string
    {
        return $this->icon();
    }
}
