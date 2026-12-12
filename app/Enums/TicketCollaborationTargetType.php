<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Ziel-Typen für direkte Ticket-Beteiligungen / Zuarbeiten (F-077).
 */
enum TicketCollaborationTargetType: string
{
    case USER           = 'user';
    case CUSTOM_GROUP   = 'custom_group';
    case LDAP_GROUP     = 'ldap_group';
    case IRM_POSITION   = 'irm_position';
    case SERVICE_CENTER = 'service_center';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ticket_collaboration_target_type.label.' . $this->value, [], $locale);
    }

    public function iconName(): string
    {
        return match ($this) {
            self::USER           => 'user',
            self::CUSTOM_GROUP,
            self::LDAP_GROUP     => 'users',
            self::IRM_POSITION   => 'shield',
            self::SERVICE_CENTER => 'layers',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::USER           => 'badge-info',
            self::CUSTOM_GROUP   => 'badge-neutral',
            self::LDAP_GROUP     => 'badge-neutral',
            self::IRM_POSITION   => 'badge-primary',
            self::SERVICE_CENTER => 'badge-warning',
        };
    }
}
