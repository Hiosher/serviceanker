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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_type.label.' . $this->value, [], $locale);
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
