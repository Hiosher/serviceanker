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

    public function iconKey(): string
    {
        return match ($this) {
            self::SERVER        => 'server',
            self::WORKSTATION   => 'workstation',
            self::NETWORK       => 'network',
            self::SOFTWARE      => 'package',
            self::CLOUD_SERVICE => 'cloud',
            self::DATABASE      => 'database',
        };
    }

    public function icon(): string
    {
        return \App\Core\View::svgIcon($this->iconKey());
    }

    public function svg(): string
    {
        return $this->icon();
    }
}
