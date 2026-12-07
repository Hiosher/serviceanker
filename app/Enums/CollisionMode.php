<?php
declare(strict_types=1);

namespace App\Enums;

enum CollisionMode: string
{
    case VIEWING = 'viewing';
    case TYPING  = 'typing';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.collision_mode.label.' . $this->value, [], $locale);
    }
}
