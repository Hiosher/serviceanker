<?php
declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case REQUESTER = 'requester';
    case AGENT     = 'agent';
    case TEAMLEAD  = 'teamlead';
    case APPROVER  = 'approver';
    case REVISOR       = 'revisor';
    case ASSET_MANAGER = 'asset_manager';
    case ADMIN         = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::REQUESTER     => 'Melder / Endanwender (Requester)',
            self::AGENT         => 'Service Desk Agent',
            self::TEAMLEAD      => 'Teamleiter / Service Owner',
            self::APPROVER      => 'Genehmiger / CAB-Mitglied (Approver)',
            self::REVISOR       => 'IT-Revisor / Auditor (Read-Only)',
            self::ASSET_MANAGER => 'Asset Manager / CMDB-Verwalter',
            self::ADMIN         => 'Systemadministrator',
        };
    }

    public function isReadOnly(): bool
    {
        return $this === self::REVISOR;
    }

    public function isStaff(): bool
    {
        return match ($this) {
            self::AGENT, self::TEAMLEAD, self::ASSET_MANAGER, self::ADMIN => true,
            default => false,
        };
    }
}
