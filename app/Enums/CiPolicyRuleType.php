<?php
declare(strict_types=1);

namespace App\Enums;

enum CiPolicyRuleType: string
{
    case MISSING_OWNER        = 'missing_owner';
    case MISSING_RELATIONSHIP = 'missing_relationship';
    case UNLINKED_CONTRACT    = 'unlinked_contract';
    case LIFECYCLE_STALE      = 'lifecycle_stale';

    public function label(): string
    {
        return match ($this) {
            self::MISSING_OWNER        => 'Fehlender Verantwortlicher',
            self::MISSING_RELATIONSHIP => 'Keine CI-Beziehungen',
            self::UNLINKED_CONTRACT    => 'Fehlender Wartungsvertrag',
            self::LIFECYCLE_STALE      => 'Veralteter Lebenszyklus / Kein Sync',
        };
    }
}

