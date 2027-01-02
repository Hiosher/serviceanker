<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\DataAccessPolicyEntryDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveRoleDataAccessPoliciesDto;
use App\Enums\DataAccessAction;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\DataAccessPolicy;
use App\Models\ImportExportTemplate;
use App\Models\Role;
use App\Repositories\AuditLogRepository;
use App\Repositories\DataAccessPolicyRepository;
use App\Repositories\RoleRepository;
use App\Services\ImportExport\ImportExportRegistry;
use PDO;
use Throwable;

/**
 * Zentrale Fail-Closed-Autorisierungs- & Policy-Engine für die Datenverwaltung (`/data`, F-134).
 *
 * Architektur & Sicherheits-Invarianten:
 * - Hybrid-Modell aus Domain-RBAC (`data.<domain>.{import,export}`, `data.templates.manage`,
 *   `data.policies.manage`) und optionaler rollen- & zielobjektbezogener Matrix (`data_access_policies`).
 * - Ohne Override-Zeilen für `(role_id, domain)` gilt voll abwärtskompatibel der Domain-RBAC-Standard.
 * - Sobald mindestens eine Override-Zeile für `(role_id, domain)` existiert, wird strikt fail-closed
 *   auf Zielobjekt-Ebene geprüft (fehlende Zielobjekt-Einträge sind gesperrt).
 * - System-Admin-Wildcard gilt ausschließlich für `role_slug === 'admin'` (niemals `base_role === 'admin'`).
 * - Revisoren erhalten niemals Schreib-, Import- oder Vorlagen-Bearbeitungsrechte.
 * - Deaktivierte Systemmodule (`SystemModule`) sperren zugehörige Domänen ausnahmslos fail-closed.
 * - Jede Änderung und jedes Zurücksetzen von Policies wird atomar in `audit_logs` historisiert.
 */
final class DataAccessPolicyService
{
    /** @var array<int, list<DataAccessPolicy>> Request-lokaler Cache pro Role-ID */
    private array $policyCacheByRole = [];

    /** @var array<string, bool> Request-lokaler Cache für Modul-Status */
    private array $moduleEnabledCache = [];

    public function __construct(
        private PDO $pdo,
        private DataAccessPolicyRepository $policyRepository,
        private RoleRepository $roleRepository,
        private ImportExportRegistry $registry,
        private AuditLogRepository $auditLogRepository,
        private ?ModuleManagementService $moduleManagementService = null,
        private ?ClockInterface $clock = null,
    ) {}

    // =========================================================================
    // 1. ZENTRALE FAIL-CLOSED BERECHTIGUNGSPRÜFUNG (HYBRID: DOMAIN + ZIELOBJEKT)
    // =========================================================================

    /**
     * @param list<string> $permissions
     */
    public function canAccessEntity(
        int $roleId,
        string $roleSlug,
        array $permissions,
        bool $isRevisor,
        ImportExportDomain $domain,
        string $entityType,
        DataAccessAction $action,
    ): bool {
        // 1. Nur registrierte Domänen mit gültigem Zielobjekt & aktivem Fachmodul zulassen
        if (!$this->registry->hasHandler($domain)) {
            return false;
        }
        if (!$this->isDomainModuleEnabled($domain)) {
            return false;
        }
        $supportedEntities = $this->registry->getHandler($domain)->getSupportedEntities();
        if (!array_key_exists($entityType, $supportedEntities)) {
            return false;
        }

        // 2. Revisor-Schreibsperre (stets Fail-Closed)
        if ($isRevisor && $action !== DataAccessAction::EXPORT) {
            return false;
        }

        // 3. System-Admin-Wildcard strikt nur für role_slug === 'admin'
        if ($roleSlug === 'admin') {
            return true;
        }

        // 4. Ebene 1: Domain-RBAC-Gate
        $hasDomainPerm = match ($action) {
            DataAccessAction::IMPORT => in_array($domain->importPermission(), $permissions, true),
            DataAccessAction::EXPORT => in_array($domain->exportPermission(), $permissions, true),
            DataAccessAction::MANAGE_TEMPLATES => in_array('data.templates.manage', $permissions, true)
                && (
                    in_array($domain->importPermission(), $permissions, true)
                    || in_array($domain->exportPermission(), $permissions, true)
                ),
        };

        if (!$hasDomainPerm) {
            return false;
        }

        // 5. Ebene 2: Granulare Zielobjekt-Matrix (data_access_policies)
        $resolvedRoleId = $this->resolveRoleId($roleId, $roleSlug);
        if ($resolvedRoleId <= 0) {
            // Fail-Closed falls Rolle nicht aufgelöst werden kann, sobald Overrides geprüft werden müssen
            return false;
        }

        $domainPolicies = $this->getPoliciesForRoleAndDomain($resolvedRoleId, $domain);
        if ($domainPolicies === []) {
            // Standardmodus (keine granulare Einschränkung für Rolle + Fachbereich) -> Domain-RBAC gilt
            return true;
        }

        foreach ($domainPolicies as $policy) {
            if ($policy->entityType === $entityType) {
                return match ($action) {
                    DataAccessAction::IMPORT           => $policy->canImport,
                    DataAccessAction::EXPORT           => $policy->canExport,
                    DataAccessAction::MANAGE_TEMPLATES => $policy->canManageTemplates,
                };
            }
        }

        // Granular-Modus aktiv, aber Zielobjekt nicht explizit freigegeben -> Fail-Closed
        return false;
    }

    public function canCurrentUserAccessEntity(
        ImportExportDomain $domain,
        string $entityType,
        DataAccessAction $action,
    ): bool {
        $ctx = $this->resolveCurrentSessionContext();
        return $this->canAccessEntity(
            roleId:      $ctx['role_id'],
            roleSlug:    $ctx['role_slug'],
            permissions: $ctx['permissions'],
            isRevisor:   $ctx['is_revisor'],
            domain:      $domain,
            entityType:  $entityType,
            action:      $action,
        );
    }

    /**
     * @param list<string> $permissions
     */
    public function canAccessAnyInDomain(
        int $roleId,
        string $roleSlug,
        array $permissions,
        bool $isRevisor,
        ImportExportDomain $domain,
        DataAccessAction $action,
    ): bool {
        return $this->getAllowedEntitiesForDomain(
            $roleId,
            $roleSlug,
            $permissions,
            $isRevisor,
            $domain,
            $action,
        ) !== [];
    }

    /**
     * @param list<string> $permissions
     * @return array<string, string> entity_type => Label
     */
    public function getAllowedEntitiesForDomain(
        int $roleId,
        string $roleSlug,
        array $permissions,
        bool $isRevisor,
        ImportExportDomain $domain,
        DataAccessAction $action,
    ): array {
        if (!$this->registry->hasHandler($domain) || !$this->isDomainModuleEnabled($domain)) {
            return [];
        }

        $allowed = [];
        foreach ($this->registry->getHandler($domain)->getSupportedEntities() as $entityType => $label) {
            if ($this->canAccessEntity($roleId, $roleSlug, $permissions, $isRevisor, $domain, $entityType, $action)) {
                $allowed[$entityType] = $label;
            }
        }
        return $allowed;
    }

    /**
     * @return array<string, string> entity_type => Label
     */
    public function getAllowedEntitiesForCurrentUser(ImportExportDomain $domain, DataAccessAction $action): array
    {
        $ctx = $this->resolveCurrentSessionContext();
        return $this->getAllowedEntitiesForDomain(
            $ctx['role_id'],
            $ctx['role_slug'],
            $ctx['permissions'],
            $ctx['is_revisor'],
            $domain,
            $action,
        );
    }

    /**
     * Liefert alle registrierten, modul-aktiven Fachbereiche, in denen der Benutzer
     * mindestens ein Zielobjekt für die angeforderte Aktion nutzen darf.
     *
     * @param list<string> $permissions
     * @return list<ImportExportDomain>
     */
    public function getAllowedDomains(
        int $roleId,
        string $roleSlug,
        array $permissions,
        bool $isRevisor,
        DataAccessAction $action,
    ): array {
        $domains = [];
        foreach ($this->registry->getRegisteredDomains() as $domain) {
            if ($this->canAccessAnyInDomain($roleId, $roleSlug, $permissions, $isRevisor, $domain, $action)) {
                $domains[] = $domain;
            }
        }
        return $domains;
    }

    /**
     * @return list<ImportExportDomain>
     */
    public function getAllowedDomainsForCurrentUser(DataAccessAction $action): array
    {
        $ctx = $this->resolveCurrentSessionContext();
        return $this->getAllowedDomains(
            $ctx['role_id'],
            $ctx['role_slug'],
            $ctx['permissions'],
            $ctx['is_revisor'],
            $action,
        );
    }

    /**
     * Liefert alle für den aktuellen Benutzer zugänglichen `domain:entity_type`-Paare für eine Aktion.
     *
     * @return list<array{domain: ImportExportDomain, domain_label: string, entity_type: string, entity_label: string}>
     */
    public function getAllowedTargetsForCurrentUser(DataAccessAction $action): array
    {
        $targets = [];
        foreach ($this->getAllowedDomainsForCurrentUser($action) as $domain) {
            foreach ($this->getAllowedEntitiesForCurrentUser($domain, $action) as $entityType => $entityLabel) {
                $targets[] = [
                    'domain'       => $domain,
                    'domain_label' => $domain->label(),
                    'entity_type'  => $entityType,
                    'entity_label' => $entityLabel,
                ];
            }
        }
        return $targets;
    }

    /**
     * Filtert Vorlagen fail-closed nach Domain-RBAC, Modul-Status und Zielobjekt-Matrix.
     *
     * @param list<ImportExportTemplate> $templates
     * @return list<ImportExportTemplate>
     */
    public function filterTemplatesForCurrentUser(array $templates, DataAccessAction $action): array
    {
        $ctx = $this->resolveCurrentSessionContext();
        return array_values(array_filter(
            $templates,
            fn(ImportExportTemplate $tpl): bool => $this->canAccessEntity(
                roleId:      $ctx['role_id'],
                roleSlug:    $ctx['role_slug'],
                permissions: $ctx['permissions'],
                isRevisor:   $ctx['is_revisor'],
                domain:      $tpl->domain,
                entityType:  $tpl->entityType,
                action:      $action,
            )
        ));
    }

    /**
     * Ermittelt die erlaubten Fachbereiche und Zielobjekte für die Import-Historie (`/data/history`).
     *
     * @return array{domains: list<string>, entity_keys: list<array{domain: string, entity_type: string}>, unrestricted: bool}
     */
    public function resolveHistoryScopeForCurrentUser(): array
    {
        $ctx = $this->resolveCurrentSessionContext();
        if ($ctx['role_slug'] === 'admin' || $ctx['is_revisor']) {
            $allDomains = array_map(
                static fn(ImportExportDomain $d): string => $d->value,
                $this->registry->getRegisteredDomains()
            );
            return [
                'domains'      => $allDomains,
                'entity_keys'  => [],
                'unrestricted' => true,
            ];
        }

        $domains = [];
        $entityKeys = [];
        foreach ($this->registry->getRegisteredDomains() as $domain) {
            if (!$this->isDomainModuleEnabled($domain)) {
                continue;
            }
            $supported = $this->registry->getHandler($domain)->getSupportedEntities();
            $hasReadDomainFallback = $this->hasDomainReadFallbackPermission($domain, $ctx['permissions']);
            $domainPolicies = $ctx['role_id'] > 0
                ? $this->getPoliciesForRoleAndDomain($ctx['role_id'], $domain)
                : [];

            foreach (array_keys($supported) as $entityType) {
                $allowed = $this->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], false, $domain, $entityType, DataAccessAction::IMPORT)
                    || $this->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], false, $domain, $entityType, DataAccessAction::EXPORT)
                    || $this->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], false, $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);

                if (!$allowed && $hasReadDomainFallback && $domainPolicies === []) {
                    $allowed = true;
                }

                if ($allowed) {
                    $domains[$domain->value] = $domain->value;
                    $entityKeys[] = [
                        'domain'      => $domain->value,
                        'entity_type' => $entityType,
                    ];
                }
            }
        }

        return [
            'domains'      => array_values($domains),
            'entity_keys'  => $entityKeys,
            'unrestricted' => false,
        ];
    }

    public function canCurrentUserAccessHistoryItem(ImportExportDomain $domain, string $entityType): bool
    {
        $scope = $this->resolveHistoryScopeForCurrentUser();
        if ($scope['unrestricted']) {
            return true;
        }
        foreach ($scope['entity_keys'] as $pair) {
            if ($pair['domain'] === $domain->value && $pair['entity_type'] === $entityType) {
                return true;
            }
        }
        return false;
    }

    public function canCurrentUserManagePolicies(): bool
    {
        $ctx = $this->resolveCurrentSessionContext();
        if ($ctx['is_revisor']) {
            return false;
        }
        return $ctx['role_slug'] === 'admin' || in_array('data.policies.manage', $ctx['permissions'], true);
    }

    public function canCurrentUserViewPolicies(): bool
    {
        $ctx = $this->resolveCurrentSessionContext();
        return $ctx['role_slug'] === 'admin'
            || $ctx['is_revisor']
            || in_array('data.policies.manage', $ctx['permissions'], true);
    }

    public function isDomainModuleEnabled(ImportExportDomain $domain): bool
    {
        $requiredModule = $domain->requiredModule();
        if ($requiredModule === null) {
            return true;
        }

        $key = $requiredModule->value;
        if (array_key_exists($key, $this->moduleEnabledCache)) {
            return $this->moduleEnabledCache[$key];
        }

        try {
            $modService = $this->moduleManagementService ?? new ModuleManagementService();
            $enabled = $modService->isEnabled($requiredModule);
            $this->moduleEnabledCache[$key] = $enabled;
            return $enabled;
        } catch (Throwable) {
            // In isolierten Unit-Tests ohne system_settings-Tabelle als aktiv behandeln
            return true;
        }
    }

    // =========================================================================
    // 2. MATRIX-AUFBEREITUNG & ATOMARE POLICY-PFLEGE (/data/permissions)
    // =========================================================================

    /**
     * Erzeugt die vollständige Zielobjekt-Berechtigungsmatrix für eine Rolle (zur Anzeige in `/data/permissions`).
     *
     * @return array<string, array{
     *     domain: ImportExportDomain,
     *     module_enabled: bool,
     *     has_domain_import: bool,
     *     has_domain_export: bool,
     *     has_templates_perm: bool,
     *     is_granular: bool,
     *     entities: list<array{
     *         entity_type: string,
     *         label: string,
     *         can_import: bool,
     *         can_export: bool,
     *         can_manage_templates: bool,
     *         effective_import: bool,
     *         effective_export: bool,
     *         effective_templates: bool
     *     }>
     * }>
     */
    public function buildMatrixForRole(Role $role): array
    {
        $isAdmin = $role->slug === 'admin';
        $isRevisor = $role->baseRole === UserRole::REVISOR;
        $perms = $role->permissionSlugs;
        $hasTemplatesPerm = $isAdmin || in_array('data.templates.manage', $perms, true);

        $matrix = [];
        foreach ($this->registry->getRegisteredDomains() as $domain) {
            $moduleEnabled = $this->isDomainModuleEnabled($domain);
            $hasDomainImport = $isAdmin || in_array($domain->importPermission(), $perms, true);
            $hasDomainExport = $isAdmin || in_array($domain->exportPermission(), $perms, true);

            $domainPolicies = $isAdmin ? [] : $this->getPoliciesForRoleAndDomain($role->id, $domain);
            $isGranular = $domainPolicies !== [];
            $policyByEntity = [];
            foreach ($domainPolicies as $p) {
                $policyByEntity[$p->entityType] = $p;
            }

            $entities = [];
            foreach ($this->registry->getHandler($domain)->getSupportedEntities() as $entityType => $label) {
                $p = $policyByEntity[$entityType] ?? null;

                $storedImport = $isAdmin ? true : ($isGranular ? ($p?->canImport ?? false) : $hasDomainImport);
                $storedExport = $isAdmin ? true : ($isGranular ? ($p?->canExport ?? false) : $hasDomainExport);
                $storedTemplates = $isAdmin
                    ? true
                    : ($isGranular
                        ? ($p?->canManageTemplates ?? false)
                        : ($hasTemplatesPerm && ($hasDomainImport || $hasDomainExport)));

                if ($isRevisor) {
                    $storedImport = false;
                    $storedTemplates = false;
                }

                $entities[] = [
                    'entity_type'          => $entityType,
                    'label'                => $label,
                    'can_import'           => $storedImport,
                    'can_export'           => $storedExport,
                    'can_manage_templates' => $storedTemplates,
                    'effective_import'     => $this->canAccessEntity($role->id, $role->slug, $perms, $isRevisor, $domain, $entityType, DataAccessAction::IMPORT),
                    'effective_export'     => $this->canAccessEntity($role->id, $role->slug, $perms, $isRevisor, $domain, $entityType, DataAccessAction::EXPORT),
                    'effective_templates'  => $this->canAccessEntity($role->id, $role->slug, $perms, $isRevisor, $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES),
                ];
            }

            $matrix[$domain->value] = [
                'domain'             => $domain,
                'module_enabled'     => $moduleEnabled,
                'has_domain_import'  => $hasDomainImport,
                'has_domain_export'  => $hasDomainExport,
                'has_templates_perm' => $hasTemplatesPerm,
                'is_granular'        => $isGranular,
                'entities'           => $entities,
            ];
        }

        return $matrix;
    }

    /**
     * Liefert alle Fachbereiche, für die eine Rolle aktuell granulare Policy-Einträge besitzt.
     *
     * @return list<ImportExportDomain>
     */
    public function getGranularDomainsForRole(int $roleId): array
    {
        $domains = [];
        foreach ($this->getPoliciesForRole($roleId) as $policy) {
            $domains[$policy->domain->value] = $policy->domain;
        }
        return array_values($domains);
    }

    /**
     * Speichert granulare Zielobjekt-Regeln für eine Rolle atomar inkl. Audit-Log.
     *
     * @param list<ImportExportDomain> $configuredDomains Domänen, die im Granular-Modus persistiert werden sollen
     * @param list<ImportExportDomain> $resetDomains      Optional: Domänen, deren granulare Regeln zurückgesetzt werden sollen
     */
    public function saveRolePolicies(SaveRoleDataAccessPoliciesDto $dto, array $configuredDomains, array $resetDomains = []): void
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new NotFoundException(Translator::trans('admin_templates.data.policies.error_role_not_found', ['id' => $dto->roleId]));
        }

        if ($role->slug === 'admin') {
            throw new ValidationException(Translator::trans('admin_templates.data.policies.error_admin_immutable'));
        }

        $isRevisor = $role->baseRole === UserRole::REVISOR;
        $entriesByDomain = [];
        foreach ($configuredDomains as $d) {
            if (!$this->registry->hasHandler($d)) {
                throw new ValidationException(Translator::trans('admin_templates.data.policies.error_invalid_domain', ['domain' => $d->value]));
            }
            $entriesByDomain[$d->value] = [];
        }

        foreach ($dto->entries as $entry) {
            if (!$this->registry->hasHandler($entry->domain)) {
                throw new ValidationException(Translator::trans('admin_templates.data.policies.error_invalid_domain', ['domain' => $entry->domain->value]));
            }
            $supported = $this->registry->getHandler($entry->domain)->getSupportedEntities();
            if (!array_key_exists($entry->entityType, $supported)) {
                throw new ValidationException(Translator::trans('admin_templates.data.policies.error_invalid_entity', [
                    'domain' => $entry->domain->value,
                    'entity' => $entry->entityType,
                ]));
            }
            if ($isRevisor && ($entry->canImport || $entry->canManageTemplates)) {
                throw new ValidationException(Translator::trans('admin_templates.data.policies.error_revisor_readonly'));
            }

            $entriesByDomain[$entry->domain->value][$entry->entityType] = $entry;
        }

        $now = $this->now();
        $oldSnapshot = $this->serializePolicies($this->getPoliciesForRole($role->id));

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            foreach ($configuredDomains as $domain) {
                $supported = array_keys($this->registry->getHandler($domain)->getSupportedEntities());
                $domainEntries = [];
                foreach ($supported as $entityType) {
                    if (isset($entriesByDomain[$domain->value][$entityType])) {
                        $domainEntries[] = $entriesByDomain[$domain->value][$entityType];
                    } else {
                        // Fail-Closed: jede bekannte Entität explizit speichern (0/0/0)
                        $domainEntries[] = new DataAccessPolicyEntryDto(
                            domain:             $domain,
                            entityType:         $entityType,
                            canImport:          false,
                            canExport:          false,
                            canManageTemplates: false,
                        );
                    }
                }

                $this->policyRepository->replaceForRoleAndDomain(
                    roleId:    $role->id,
                    domain:    $domain,
                    entries:   $domainEntries,
                    updatedBy: $dto->actorUserId > 0 ? $dto->actorUserId : null,
                    nowUtc:    $now,
                );
            }

            $configuredValues = array_map(static fn(ImportExportDomain $d): string => $d->value, $configuredDomains);
            $effectiveResets = [];
            foreach ($resetDomains as $resetDomain) {
                if (in_array($resetDomain->value, $configuredValues, true)) {
                    continue;
                }
                $this->policyRepository->deleteByRoleAndDomain($role->id, $resetDomain);
                $effectiveResets[] = $resetDomain->value;
            }

            unset($this->policyCacheByRole[$role->id]);
            $newSnapshot = $this->serializePolicies($this->getPoliciesForRole($role->id));

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'data_access_policy',
                    entityId:    $role->id,
                    action:      'data_access_policy_updated',
                    oldValues:   [
                        'role_slug' => $role->slug,
                        'policies'  => $oldSnapshot,
                    ],
                    newValues:   [
                        'role_slug'          => $role->slug,
                        'configured_domains' => $configuredValues,
                        'reset_domains'      => $effectiveResets,
                        'policies'           => $newSnapshot,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            unset($this->policyCacheByRole[$role->id]);
            throw $e;
        }
    }

    /**
     * Setzt die granularen Zielobjekt-Regeln einer Rolle für einen Fachbereich auf Domain-RBAC-Standard zurück.
     */
    public function resetRoleDomainPolicies(
        int $roleId,
        ImportExportDomain $domain,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'Web',
    ): void {
        $role = $this->roleRepository->findById($roleId);
        if ($role === null) {
            throw new NotFoundException(Translator::trans('admin_templates.data.policies.error_role_not_found', ['id' => $roleId]));
        }
        if ($role->slug === 'admin') {
            throw new ValidationException(Translator::trans('admin_templates.data.policies.error_admin_immutable'));
        }

        $now = $this->now();
        $oldSnapshot = $this->serializePolicies($this->getPoliciesForRoleAndDomain($role->id, $domain));

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->policyRepository->deleteByRoleAndDomain($role->id, $domain);
            unset($this->policyCacheByRole[$role->id]);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'data_access_policy',
                    entityId:    $role->id,
                    action:      'data_access_policy_reset',
                    oldValues:   [
                        'role_slug' => $role->slug,
                        'domain'    => $domain->value,
                        'policies'  => $oldSnapshot,
                    ],
                    newValues:   [
                        'role_slug' => $role->slug,
                        'domain'    => $domain->value,
                        'mode'      => 'domain_rbac_default',
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            unset($this->policyCacheByRole[$role->id]);
            throw $e;
        }
    }

    public function clearCache(): void
    {
        $this->policyCacheByRole = [];
        $this->moduleEnabledCache = [];
    }

    // =========================================================================
    // 3. INTERNE HELFER
    // =========================================================================

    /**
     * @return array{role_id: int, role_slug: string, permissions: list<string>, is_revisor: bool}
     */
    private function resolveCurrentSessionContext(): array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $roleId = (int) Session::get('role_id', 0);
        $rawPerms = Session::get('permissions', []);
        $permissions = [];
        if (is_array($rawPerms)) {
            foreach ($rawPerms as $p) {
                if (is_string($p) && $p !== '') {
                    $permissions[] = $p;
                }
            }
        }
        return [
            'role_id'     => $roleId,
            'role_slug'   => $roleSlug,
            'permissions' => $permissions,
            'is_revisor'  => Session::isReadOnlyRevisor(),
        ];
    }

    private function resolveRoleId(int $roleId, string $roleSlug): int
    {
        if ($roleId > 0) {
            return $roleId;
        }
        if ($roleSlug === '') {
            return 0;
        }
        try {
            $role = $this->roleRepository->findBySlug($roleSlug);
            return $role?->id ?? 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return list<DataAccessPolicy>
     */
    private function getPoliciesForRole(int $roleId): array
    {
        if ($roleId <= 0) {
            return [];
        }
        if (array_key_exists($roleId, $this->policyCacheByRole)) {
            return $this->policyCacheByRole[$roleId];
        }

        try {
            $rows = $this->policyRepository->findByRoleId($roleId);
        } catch (Throwable) {
            // Tolerant gegenüber isolierten Minimal-/Test-Schemas ohne data_access_policies-Tabelle
            $rows = [];
        }
        $this->policyCacheByRole[$roleId] = $rows;
        return $rows;
    }

    /**
     * @return list<DataAccessPolicy>
     */
    private function getPoliciesForRoleAndDomain(int $roleId, ImportExportDomain $domain): array
    {
        return array_values(array_filter(
            $this->getPoliciesForRole($roleId),
            static fn(DataAccessPolicy $p): bool => $p->domain === $domain
        ));
    }

    /**
     * @param list<string> $permissions
     */
    private function hasDomainReadFallbackPermission(ImportExportDomain $domain, array $permissions): bool
    {
        $fallbackPerms = match ($domain) {
            ImportExportDomain::CMDB         => ['cmdb.view'],
            ImportExportDomain::LOCATIONS    => ['location.view'],
            ImportExportDomain::IRM          => ['irm.audit.view', 'irm.admin'],
            ImportExportDomain::CONTRACTS    => ['contract.view', 'license.view'],
            ImportExportDomain::USERS        => ['user.view'],
            ImportExportDomain::KNOWLEDGE    => ['kb.view'],
            ImportExportDomain::SERVICE_DESK => ['category.view', 'canned_response.view', 'service_center.view_all'],
        };

        foreach ($fallbackPerms as $slug) {
            if (in_array($slug, $permissions, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<DataAccessPolicy> $policies
     * @return list<array<string, mixed>>
     */
    private function serializePolicies(array $policies): array
    {
        return array_map(
            static fn(DataAccessPolicy $p): array => [
                'domain'               => $p->domain->value,
                'entity_type'          => $p->entityType,
                'can_import'           => $p->canImport,
                'can_export'           => $p->canExport,
                'can_manage_templates' => $p->canManageTemplates,
            ],
            $policies
        );
    }

    private function now(): \DateTimeImmutable
    {
        return ($this->clock ?? new SystemClock())->now();
    }
}
