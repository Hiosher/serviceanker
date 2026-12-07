<?php
declare(strict_types=1);

namespace App\Enums;

enum DeflectionResultType: string
{
    case KB_ARTICLE   = 'kb_article';
    case SERVICE_ITEM = 'service_item';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.deflection_result_type.label.' . $this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::KB_ARTICLE   => \App\Core\View::svgIcon('book'),
            self::SERVICE_ITEM => \App\Core\View::svgIcon('cart'),
        };
    }

    public function svg(): string
    {
        return $this->icon();
    }
}
