<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportExportDomain: string
{
    case CMDB = 'cmdb';
    case LOCATIONS = 'locations';
    case IRM = 'irm';
    case CONTRACTS = 'contracts';
    case USERS = 'users';
    case KNOWLEDGE = 'knowledge';
    case SERVICE_DESK = 'service_desk';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_export_domain.label.' . $this->value, [], $locale);
    }

    /**
     * Liefert das zugehörige Systemmodul für die Fail-Closed-Modulprüfung (null = Kernfunktion).
     */
    public function requiredModule(): ?SystemModule
    {
        return match ($this) {
            self::CMDB      => SystemModule::CMDB,
            self::IRM       => SystemModule::IRM,
            self::CONTRACTS => SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT,
            self::KNOWLEDGE => SystemModule::KNOWLEDGE_BASE,
            self::LOCATIONS,
            self::USERS,
            self::SERVICE_DESK => null,
        };
    }

    public function importPermission(): string
    {
        return 'data.' . $this->value . '.import';
    }

    public function exportPermission(): string
    {
        return 'data.' . $this->value . '.export';
    }

    /**
     * @return list<string>
     */
    public static function allImportPermissions(): array
    {
        return array_map(static fn(self $d): string => $d->importPermission(), self::cases());
    }

    /**
     * @return list<string>
     */
    public static function allExportPermissions(): array
    {
        return array_map(static fn(self $d): string => $d->exportPermission(), self::cases());
    }

    /**
     * @return list<string>
     */
    public static function allDomainPermissions(): array
    {
        $perms = [];
        foreach (self::cases() as $d) {
            $perms[] = $d->importPermission();
            $perms[] = $d->exportPermission();
        }
        return $perms;
    }
}
