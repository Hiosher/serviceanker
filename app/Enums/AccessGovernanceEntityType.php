<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Inspizierbare Kern-Entitäten der Zugriffs- & Organisations-Governance-Übersicht (F-132).
 */
enum AccessGovernanceEntityType: string
{
    case USER           = 'user';
    case ROLE           = 'role';
    case GROUP          = 'group';
    case SERVICE_CENTER = 'service_center';
    case POSITION       = 'position';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.access_governance_entity_type.label.' . $this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::USER           => 'user',
            self::ROLE           => 'shield',
            self::GROUP          => 'users',
            self::SERVICE_CENTER => 'layers',
            self::POSITION       => 'git-branch',
        };
    }

    public function adminListUrl(bool $irmEnabled = true): string
    {
        return match ($this) {
            self::USER           => '/admin/users',
            self::ROLE           => '/admin/roles',
            self::GROUP          => '/admin/groups',
            self::SERVICE_CENTER => '/admin/service-centers',
            self::POSITION       => $irmEnabled ? '/irm/positions' : '/admin/settings/positions',
        };
    }
}
