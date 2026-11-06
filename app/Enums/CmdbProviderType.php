<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbProviderType: string
{
    case IDOIT = 'idoit';
    case SNIPEIT = 'snipeit';
    case GENERIC_REST = 'generic_rest';

    public function label(): string
    {
        return match ($this) {
            self::IDOIT => 'i-doit (JSON-RPC 2.0)',
            self::SNIPEIT => 'Snipe-IT (REST API)',
            self::GENERIC_REST => 'Generischer REST-Connector',
        };
    }
}

