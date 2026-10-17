<?php
declare(strict_types=1);

namespace App\Enums;

enum DeflectionResultType: string
{
    case KB_ARTICLE   = 'kb_article';
    case SERVICE_ITEM = 'service_item';

    public function label(): string
    {
        return match ($this) {
            self::KB_ARTICLE   => 'Wissensdatenbank-Artikel',
            self::SERVICE_ITEM => 'Service-Katalog-Leistung',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::KB_ARTICLE   => '📖',
            self::SERVICE_ITEM => '🛒',
        };
    }
}
