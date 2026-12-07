<?php
declare(strict_types=1);

namespace App\Enums;

enum BroadcastSeverity: string
{
    case INFO     = 'info';
    case WARNING  = 'warning';
    case CRITICAL = 'critical';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.broadcast_severity.label.' . $this->value, [], $locale);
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
