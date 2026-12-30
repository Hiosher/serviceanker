<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\Documentation\DocumentationVisibilityItemDto;
use App\DTOs\Documentation\SaveDocumentationVisibilityDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\SystemModule;
use App\Repositories\AuditLogRepository;
use App\Repositories\ModuleRepository;
use DomainException;
use PDO;
use Throwable;

/**
 * Domänen-Service für die konfigurierbare Sichtbarkeit der Benutzer-Handbücher (F-067).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Der technische Modulstatus (`SystemModule`) bildet stets die Obergrenze: Deaktivierte Module
 *   bleiben für Nicht-Admins/Nicht-Revisoren immer ausgeblendet (`effectiveVisible = adminEnabled && isModuleActive`).
 * - Administratoren (`system.settings` oder Rolle `admin`) und Revisoren (`revisor`) behalten jederzeit
 *   ungefilterten Zugriff auf alle Dokumente im administrativen Dokumentations-Center (`/documentation/admin`).
 * - Persistenz erfolgt portabel als JSON-Objekt in `system_settings` (`documentation.user_visibility`)
 *   inkl. atomarem Audit-Trail (`AuditLogRepository`, Architekturregel 5 & 7).
 */
class DocumentationVisibilityService
{
    public const SETTING_KEY = 'documentation.user_visibility';

    /**
     * Alle 16 Benutzer-Modulhandbücher (Anwendungs-Basis + 15 Systemmodule).
     *
     * @var list<string>
     */
    public const ALL_MODULE_USER_DOCS = [
        'modules/user/00_base.md',
        'modules/user/01_ticketing.md',
        'modules/user/02_change_management.md',
        'modules/user/03_cmdb.md',
        'modules/user/04_irm.md',
        'modules/user/05_knowledge_base.md',
        'modules/user/06_reporting_csat.md',
        'modules/user/07_status_page.md',
        'modules/user/08_ai_assistant.md',
        'modules/user/09_problem_management.md',
        'modules/user/10_major_incidents.md',
        'modules/user/11_canned_responses_macros.md',
        'modules/user/12_contract_and_license_management.md',
        'modules/user/13_app_procurement.md',
        'modules/user/14_scim.md',
        'modules/user/15_self_service_orders.md',
    ];

    /**
     * Alle 16 Admin-Modulhandbücher (Anwendungs-Basis + 15 Systemmodule).
     *
     * @var list<string>
     */
    public const ALL_MODULE_ADMIN_DOCS = [
        'modules/admin/00_base.md',
        'modules/admin/01_ticketing.md',
        'modules/admin/02_change_management.md',
        'modules/admin/03_cmdb.md',
        'modules/admin/04_irm.md',
        'modules/admin/05_knowledge_base.md',
        'modules/admin/06_reporting_csat.md',
        'modules/admin/07_status_page.md',
        'modules/admin/08_ai_assistant.md',
        'modules/admin/09_problem_management.md',
        'modules/admin/10_major_incidents.md',
        'modules/admin/11_canned_responses_macros.md',
        'modules/admin/12_contract_and_license_management.md',
        'modules/admin/13_app_procurement.md',
        'modules/admin/14_scim.md',
        'modules/admin/15_self_service_orders.md',
    ];

    /**
     * Erlaubte Dokumente pro Benutzerrolle (Whitelist als Obergrenze).
     * Rollen mit `system.settings` oder `admin` haben unbeschränkten Vollzugriff.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_ALLOWED_DOCS = [
        'requester' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'modules/user/00_base.md',
            'modules/user/01_ticketing.md',
            'modules/user/04_irm.md',
            'modules/user/05_knowledge_base.md',
            'modules/user/06_reporting_csat.md',
            'modules/user/07_status_page.md',
            'modules/user/13_app_procurement.md',
            'modules/user/15_self_service_orders.md',
        ],
        'agent' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
            'PERMISSIONS.md',
            'roadmap.md',
            'CHANGELOG.md',
            ...self::ALL_MODULE_USER_DOCS,
        ],
        'teamlead' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
            'PERMISSIONS.md',
            'roadmap.md',
            'CHANGELOG.md',
            ...self::ALL_MODULE_USER_DOCS,
        ],
        'approver' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/03_approver_guide.md',
            'PERMISSIONS.md',
            'roadmap.md',
            'CHANGELOG.md',
            ...self::ALL_MODULE_USER_DOCS,
        ],
        'asset_manager' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/04_itil_specialist_guide.md',
            'PERMISSIONS.md',
            'roadmap.md',
            'CHANGELOG.md',
            ...self::ALL_MODULE_USER_DOCS,
        ],
        'revisor' => [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
            'ADMIN_MANUAL.md',
            'PERMISSIONS.md',
            'hardening.md',
            'architecture_decisions.md',
            'roadmap.md',
            'CHANGELOG.md',
            ...self::ALL_MODULE_USER_DOCS,
            ...self::ALL_MODULE_ADMIN_DOCS,
        ],
    ];

    /** @var array<string, bool>|null Request-lokaler Cache der ausgeblendeten Dokumentpfade (`path => true`) */
    private static ?array $hiddenDocsCache = null;

    private ?PDO $pdo;
    private ?ModuleRepository $repository;
    private ModuleManagementService $moduleService;
    private ?AuditLoggerService $auditLogger;
    private ClockInterface $clock;

    public function __construct(
        ?PDO $pdo = null,
        ?ModuleRepository $repository = null,
        ?ModuleManagementService $moduleService = null,
        ?AuditLoggerService $auditLogger = null,
        ?ClockInterface $clock = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo           = $resolvedPdo;
        $this->repository    = $repository ?? ($this->pdo !== null ? new ModuleRepository($this->pdo) : null);
        $this->moduleService = $moduleService ?? new ModuleManagementService($this->pdo, $this->repository);
        $this->clock         = $clock ?? new SystemClock();
        $this->auditLogger   = $auditLogger ?? ($this->pdo !== null ? new AuditLoggerService(new AuditLogRepository($this->pdo), $this->clock) : null);
    }

    public static function clearCache(): void
    {
        self::$hiddenDocsCache = null;
    }

    /**
     * Liefert die kanonischen Definitionen aller durch Admins konfigurierbaren Anwender-Dokumente.
     *
     * @return list<array{path: string, title: string, category: string, category_label: string, required_module: ?SystemModule}>
     */
    public function getConfigurableDefinitions(): array
    {
        $defs = [
            [
                'path'            => 'USER_MANUAL.md',
                'title'           => 'Benutzer- & Bedienerhandbuch (Gesamtübersicht)',
                'category'        => 'master',
                'category_label'  => 'Master- & Überblicks-Dokumente',
                'required_module' => null,
            ],
            [
                'path'            => 'PERMISSIONS.md',
                'title'           => 'Rollen- & Berechtigungsreferenz (RBAC)',
                'category'        => 'master',
                'category_label'  => 'Master- & Überblicks-Dokumente',
                'required_module' => null,
            ],
            [
                'path'            => 'roadmap.md',
                'title'           => 'Produkt-Roadmap & Erweiterungen',
                'category'        => 'master',
                'category_label'  => 'Master- & Überblicks-Dokumente',
                'required_module' => null,
            ],
            [
                'path'            => 'CHANGELOG.md',
                'title'           => 'Änderungshistorie (Changelog)',
                'category'        => 'master',
                'category_label'  => 'Master- & Überblicks-Dokumente',
                'required_module' => null,
            ],
            [
                'path'            => 'user_manual/01_requester_guide.md',
                'title'           => 'Leitfaden für Melder (Requester)',
                'category'        => 'user_manuals',
                'category_label'  => 'Rollen-Handbücher',
                'required_module' => null,
            ],
            [
                'path'            => 'user_manual/02_agent_guide.md',
                'title'           => 'Leitfaden für Bearbeiter (Agent & Teamlead)',
                'category'        => 'user_manuals',
                'category_label'  => 'Rollen-Handbücher',
                'required_module' => null,
            ],
            [
                'path'            => 'user_manual/03_approver_guide.md',
                'title'           => 'Leitfaden für Genehmiger (Approver & CAB)',
                'category'        => 'user_manuals',
                'category_label'  => 'Rollen-Handbücher',
                'required_module' => null,
            ],
            [
                'path'            => 'user_manual/04_itil_specialist_guide.md',
                'title'           => 'Leitfaden für ITIL-Spezialisten (CMDB, Change, Problem)',
                'category'        => 'user_manuals',
                'category_label'  => 'Rollen-Handbücher',
                'required_module' => null,
            ],
            [
                'path'            => 'modules/user/00_base.md',
                'title'           => 'Anwendungs-Basis (Anmeldung, Navigation, Profil & Suche)',
                'category'        => 'module_user_manuals',
                'category_label'  => 'Modul-Handbücher (Anwender)',
                'required_module' => null,
            ],
        ];

        foreach (SystemModule::cases() as $module) {
            $defs[] = [
                'path'            => $module->userManualDocPath(),
                'title'           => $module->label(),
                'category'        => 'module_user_manuals',
                'category_label'  => 'Modul-Handbücher (Anwender)',
                'required_module' => $module,
            ];
        }

        return $defs;
    }

    /**
     * @return list<DocumentationVisibilityItemDto>
     */
    public function getConfigurableItems(): array
    {
        $hiddenMap = $this->getHiddenDocsMap();
        $items = [];

        foreach ($this->getConfigurableDefinitions() as $def) {
            $path           = $def['path'];
            $reqModule      = $def['required_module'];
            $adminEnabled   = !isset($hiddenMap[$path]);
            $isModuleActive = $reqModule === null || $this->moduleService->isEnabled($reqModule);

            $items[] = new DocumentationVisibilityItemDto(
                path:             $path,
                title:            $def['title'],
                category:         $def['category'],
                categoryLabel:    $def['category_label'],
                requiredModule:   $reqModule,
                adminEnabled:     $adminEnabled,
                isModuleActive:   $isModuleActive,
                effectiveVisible: $adminEnabled && $isModuleActive,
            );
        }

        return $items;
    }

    /**
     * Prüft, ob ein bestimmtes Anwender-Dokument für Nicht-Admins/Nicht-Revisoren effektiv sichtbar ist.
     */
    public function isDocumentVisibleForUsers(string $docPath): bool
    {
        $hiddenMap = $this->getHiddenDocsMap();
        if (isset($hiddenMap[$docPath])) {
            return false;
        }

        $module = $this->resolveModuleForDocPath($docPath);
        if ($module !== null && !$this->moduleService->isEnabled($module)) {
            return false;
        }

        return true;
    }

    /**
     * Prüft, ob das Benutzer-Handbuch (und zugehörige Abschnitte in USER_MANUAL.md) für ein Modul sichtbar ist.
     */
    public function isModuleUserManualVisible(SystemModule|string $module): bool
    {
        $enum = $module instanceof SystemModule ? $module : SystemModule::tryFrom($module);
        if ($enum === null) {
            return false;
        }

        if (!$this->moduleService->isEnabled($enum)) {
            return false;
        }

        $hiddenMap = $this->getHiddenDocsMap();
        return !isset($hiddenMap[$enum->userManualDocPath()]);
    }

    /**
     * Ermittelt die erlaubten Dokumente für eine Benutzerrolle.
     * Gibt `null` zurück, wenn unbeschränkter Vollzugriff (Admin / `system.settings`) besteht.
     *
     * @return list<string>|null
     */
    public function getAllowedDocsForRole(string $roleSlug, bool $hasAdminSettingsPermission = false): ?array
    {
        if ($hasAdminSettingsPermission || $roleSlug === 'admin') {
            return null;
        }

        $docs = self::ROLE_ALLOWED_DOCS[$roleSlug] ?? self::ROLE_ALLOWED_DOCS['requester'];

        // Revisoren sehen zu Revisionszwecken immer alle Handbücher (auch deaktivierter oder ausgeblendeter Module)
        if ($roleSlug === 'revisor') {
            return $docs;
        }

        return array_values(array_filter(
            $docs,
            fn (string $doc): bool => $this->isDocumentVisibleForUsers($doc)
        ));
    }

    /**
     * Prüft, ob eine Benutzerrolle auf ein konkretes Dokument (kanonischer Pfad) im Dokumentations-Center zugreifen darf.
     * Nutzt dieselbe Rollen- und Sichtbarkeitslogik wie `getAllowedDocsForRole()`, vermeidet aber unnötige DB-Zugriffe
     * für Rollen außerhalb der statischen Whitelist (z. B. `requester` bei `CHANGELOG.md`).
     */
    public function canRoleAccessDoc(string $docPath, string $roleSlug, bool $hasAdminSettingsPermission = false): bool
    {
        if ($hasAdminSettingsPermission || $roleSlug === 'admin') {
            return true;
        }

        $docs = self::ROLE_ALLOWED_DOCS[$roleSlug] ?? self::ROLE_ALLOWED_DOCS['requester'];
        if (!in_array($docPath, $docs, true)) {
            return false;
        }

        if ($roleSlug === 'revisor') {
            return true;
        }

        return $this->isDocumentVisibleForUsers($docPath);
    }

    /**
     * Prüft, ob für die gegebene Rolle mindestens ein Dokument sichtbar ist (z. B. zur Steuerung von Sidebar- & KB-Links).
     */
    public function hasAnyVisibleDocsForRole(string $roleSlug, bool $hasAdminSettingsPermission = false): bool
    {
        $allowed = $this->getAllowedDocsForRole($roleSlug, $hasAdminSettingsPermission);
        return $allowed === null || $allowed !== [];
    }

    /**
     * Speichert die Sichtbarkeitskonfiguration atomar in `system_settings` inkl. Audit-Log-Eintrag.
     */
    public function saveVisibility(SaveDocumentationVisibilityDto $dto): void
    {
        if ($this->repository === null) {
            throw new DomainException('Datenbank nicht verfügbar.');
        }

        $validPaths = [];
        foreach ($this->getConfigurableDefinitions() as $def) {
            $validPaths[$def['path']] = true;
        }

        $oldHidden = array_keys($this->getHiddenDocsMap());
        sort($oldHidden);

        $newHidden = [];
        foreach (array_keys($validPaths) as $path) {
            $isVisible = $dto->visibilityMap[$path] ?? false;
            if (!$isVisible) {
                $newHidden[] = $path;
            }
        }
        sort($newHidden);

        $payload = json_encode(['hidden_docs' => $newHidden], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new DomainException('Sichtbarkeitskonfiguration konnte nicht serialisiert werden.');
        }

        $now = $this->clock->now();
        $startedTx = $this->pdo !== null && !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->repository->setRawSetting(self::SETTING_KEY, $payload, $now);

            $this->auditLogger?->log(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'documentation_visibility_updated',
                oldValues:   ['hidden_docs' => $oldHidden],
                newValues:   ['hidden_docs' => $newHidden],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($startedTx && $this->pdo !== null && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo !== null && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        self::clearCache();
    }

    /**
     * @return array<string, bool> Map `docPath => true` für alle explizit ausgeblendeten Dokumente
     */
    private function getHiddenDocsMap(): array
    {
        if (self::$hiddenDocsCache !== null) {
            return self::$hiddenDocsCache;
        }

        $raw = $this->repository?->getRawSetting(self::SETTING_KEY);
        if ($raw === null || trim($raw) === '') {
            self::$hiddenDocsCache = [];
            return self::$hiddenDocsCache;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['hidden_docs']) || !is_array($decoded['hidden_docs'])) {
            self::$hiddenDocsCache = [];
            return self::$hiddenDocsCache;
        }

        $map = [];
        foreach ($decoded['hidden_docs'] as $docPath) {
            if (is_string($docPath) && $docPath !== '') {
                $map[$docPath] = true;
            }
        }

        self::$hiddenDocsCache = $map;
        return self::$hiddenDocsCache;
    }

    private function resolveModuleForDocPath(string $docPath): ?SystemModule
    {
        foreach (SystemModule::cases() as $module) {
            if ($docPath === $module->userManualDocPath() || $docPath === $module->adminManualDocPath()) {
                return $module;
            }
        }
        return null;
    }
}
