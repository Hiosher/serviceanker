<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\Env;
use App\Core\RequestCache;
use App\Core\SystemClock;
use App\DTOs\Module\ModuleStatusInfoDto;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ModuleRequestStatus;
use App\Enums\SystemModule;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ModuleActivationRequest;
use App\Repositories\AuditLogRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

/**
 * Domänen-Service für die modulare Funktionssteuerung (Feature-Toggles) nach dem 4-Augen-Prinzip (F-036).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Statische `.env`-Overrides (`MODULE_<KEY>_ENABLED`) haben als Notfall-Übersteuerung stets Vorrang vor dem Datenbankstatus.
 * - Statusänderungen erfordern zwingend zwei unterschiedliche Administratoren (`requested_by_user_id !== reviewed_by_user_id`),
 *   um unkontrollierte Alleingänge bei sicherheits- oder betriebskritischen Modulen zu verhindern.
 * - Atomare Transaktionsführung inkl. Append-Only Audit-Trail (Architekturregel 5 & 7).
 */
class ModuleManagementService
{
    /** @var array<string, bool> In-Memory Cache für die aktuelle Request-Lebensdauer */
    private static array $statusCache = [];

    private ?PDO $pdo;
    private ?ModuleRepository $repository;
    private ?AuditLoggerService $auditLogger;
    private ClockInterface $clock;
    private ?UserRepository $userRepository;

    public function __construct(
        ?PDO $pdo = null,
        ?ModuleRepository $repository = null,
        ?AuditLoggerService $auditLogger = null,
        ?ClockInterface $clock = null,
        ?UserRepository $userRepository = null
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo            = $resolvedPdo;
        $this->repository     = $repository ?? ($this->pdo !== null ? new ModuleRepository($this->pdo) : null);
        $this->clock          = $clock ?? new SystemClock();
        $this->auditLogger    = $auditLogger ?? ($this->pdo !== null ? new AuditLoggerService(new AuditLogRepository($this->pdo), $this->clock) : null);
        $this->userRepository = $userRepository ?? ($this->pdo !== null ? new UserRepository($this->pdo) : null);
    }

    // =========================================================================
    // 1. MODUL-STATUSABFRAGE (.ENV-OVERRIDE & DB-FALLBACK)
    // =========================================================================

    public static function clearCache(): void
    {
        self::$statusCache = [];
        RequestCache::clear();
    }

    /**
     * Prüft, ob ein Modul aktiv ist.
     * Priorität: 1. Umgebungsvariable (.env) -> 2. Datenbank (system_settings) -> 3. Standardwert (true)
     *
     * Performance-Optimierung (F-123): Bei Nutzung des Standard-`ModuleRepository` werden alle
     * `module.%.enabled`-Schalter beim ersten DB-Zugriff gebündelt in einer einzigen Abfrage geladen
     * und request-lokal in `RequestCache` hinterlegt (1 Query statt bis zu 15 je Seitenaufruf).
     */
    public function isEnabled(SystemModule|string $module): bool
    {
        $enum = $module instanceof SystemModule ? $module : SystemModule::tryFrom($module);
        if ($enum === null) {
            // Unbekanntes Modul: Standardmäßig nicht blockieren
            return true;
        }

        $key = $enum->value;
        if (isset(self::$statusCache[$key])) {
            return self::$statusCache[$key];
        }

        // 1. .env prüfen
        $envVal = $this->getEnvOverride($enum);
        if ($envVal !== null) {
            self::$statusCache[$key] = $envVal;
            return $envVal;
        }

        // 2. Datenbank prüfen (gebündeltes Preloading beim Standard-Repository)
        if ($this->repository !== null) {
            $dbVal = null;
            if ($this->pdo !== null && get_class($this->repository) === ModuleRepository::class) {
                $allSettings = RequestCache::remember(
                    $this->pdo,
                    'modules.db_settings',
                    fn (): array => $this->repository->getAllModuleSettings()
                );
                $dbVal = $allSettings[$key] ?? null;
            } else {
                $dbVal = $this->repository->getModuleSetting($key);
            }

            if ($dbVal !== null) {
                $enabled = in_array(strtolower(trim($dbVal)), ['1', 'true', 'yes', 'on'], true);
                self::$statusCache[$key] = $enabled;
                return $enabled;
            }
        }

        // 3. Fallback: SCIM ist opt-in (standardmäßig false), alle anderen Module standardmäßig true
        $default = ($enum !== SystemModule::SCIM);
        self::$statusCache[$key] = $default;
        return $default;
    }

    /**
     * Liefert detaillierte Statusinformationen für ein einzelnes Modul.
     */
    public function getModuleStatus(SystemModule $module): ModuleStatusInfoDto
    {
        $envVal = $this->getEnvOverride($module);
        $isEnvOverridden = ($envVal !== null);

        $defaultEnabled = ($module !== SystemModule::SCIM);
        $dbRaw = $this->repository?->getModuleSetting($module->value);
        $dbVal = ($dbRaw !== null) ? in_array(strtolower(trim($dbRaw)), ['1', 'true', 'yes', 'on'], true) : $defaultEnabled;

        $isEnabled = $isEnvOverridden ? (bool) $envVal : $dbVal;

        $pendingReq = $this->repository?->findPendingRequestForModule($module->value);

        return new ModuleStatusInfoDto(
            module: $module,
            isEnabled: $isEnabled,
            isEnvOverridden: $isEnvOverridden,
            envValue: $envVal,
            dbValue: $dbVal,
            hasPendingRequest: ($pendingReq !== null),
            pendingRequestId: $pendingReq?->id,
            pendingRequestedState: $pendingReq?->requestedState,
            pendingRequestedByName: $pendingReq?->requesterName
        );
    }

    /**
     * @return array<string, ModuleStatusInfoDto>
     */
    public function getAllModuleStatuses(): array
    {
        $statuses = [];
        foreach (SystemModule::cases() as $module) {
            try {
                $statuses[$module->value] = $this->getModuleStatus($module);
            } catch (Throwable) {
                $defaultEnabled = ($module !== SystemModule::SCIM);
                $statuses[$module->value] = new ModuleStatusInfoDto(
                    module: $module,
                    isEnabled: $defaultEnabled,
                    isEnvOverridden: false,
                    envValue: null,
                    dbValue: $defaultEnabled,
                    hasPendingRequest: false,
                );
            }
        }
        return $statuses;
    }

    // =========================================================================
    // 2. VIER-AUGEN-WORKFLOW (ANTRAG & ENTSCHEIDUNG) & DASHBOARD-WIDGETS
    // =========================================================================

    /**
     * Stellt einen Freigabeantrag zur Aktivierung oder Deaktivierung eines Moduls (Erstes Auge).
     */
    public function requestStateChange(RequestModuleStateChangeDto $dto): ModuleActivationRequest
    {
        $module = $dto->module;

        // Prüfen auf .env-Override
        if ($this->getEnvOverride($module) !== null) {
            throw new ValidationException(
                "Das Modul '{$module->label()}' ist per Server-Konfiguration (.env) fixiert und kann nicht geändert werden.",
                ['module' => "Das Modul '{$module->label()}' ist per Server-Konfiguration (.env) fixiert."]
            );
        }

        // Begründung prüfen
        $reason = trim($dto->reason);
        if (strlen($reason) < 5) {
            throw new ValidationException(
                'Bitte gib eine aussagekräftige Begründung (mindestens 5 Zeichen) an.',
                ['reason' => 'Bitte gib eine aussagekräftige Begründung (mindestens 5 Zeichen) an.']
            );
        }

        // Aktuellen DB-Zustand prüfen (SCIM startet im Default opt-in = false)
        $dbRaw = $this->repository?->getModuleSetting($module->value);
        $defaultEnabled = ($module !== SystemModule::SCIM);
        $currentDbState = ($dbRaw !== null)
            ? in_array(strtolower(trim($dbRaw)), ['1', 'true', 'yes', 'on'], true)
            : $defaultEnabled;

        if ($dto->requestedState === $currentDbState) {
            $stateLabel = $dto->requestedState ? 'aktiviert' : 'deaktiviert';
            throw new ValidationException(
                "Das Modul '{$module->label()}' ist in der Datenbank bereits {$stateLabel}.",
                ['state' => "Das Modul '{$module->label()}' ist in der Datenbank bereits {$stateLabel}."]
            );
        }

        // Prüfen, ob bereits ein offener Antrag vorliegt
        $existing = $this->repository?->findPendingRequestForModule($module->value);
        if ($existing !== null) {
            throw new ValidationException(
                "Für das Modul '{$module->label()}' liegt bereits ein offener Freigabeantrag vor.",
                ['module' => "Für das Modul '{$module->label()}' liegt bereits ein offener Freigabeantrag vor."]
            );
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $requestId = $this->repository->insertRequest($dto, $now);

            // Audit-Log schreiben
            $this->auditLogger->log(new RecordAuditLogDto(
                actorUserId: $dto->requestedByUserId,
                entityType:  'module_activation_request',
                entityId:    $requestId,
                action:      'module_state_change_requested',
                oldValues:   ['module' => $module->value, 'state' => $currentDbState],
                newValues:   ['module' => $module->value, 'requested_state' => $dto->requestedState, 'reason' => $reason],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->repository->findRequestById($requestId)
            ?? throw new DomainException("Erstellter Freigabeantrag ID #{$requestId} konnte nicht geladen werden.");
    }

    /**
     * Entscheidet über einen offenen Freigabeantrag (Zweites Auge).
     */
    public function reviewStateChange(ReviewModuleStateChangeDto $dto): ModuleActivationRequest
    {
        $request = $this->repository->findRequestById($dto->requestId);
        if ($request === null) {
            throw new DomainException("Freigabeantrag ID #{$dto->requestId} nicht gefunden.");
        }

        if ($request->status !== ModuleRequestStatus::PENDING) {
            throw new DomainException("Der Freigabeantrag ID #{$dto->requestId} wurde bereits bearbeitet.");
        }

        // Striktes technisches Vier-Augen-Prinzip (Dual Control)
        if ($request->requestedByUserId === $dto->reviewerUserId) {
            throw new DomainException(
                'Vier-Augen-Prinzip verletzt: Der Antragsteller kann seinen eigenen Freigabeantrag nicht selbst genehmigen oder ablehnen.'
            );
        }

        // Defense-in-Depth (SEC-07): Freigeber-Berechtigung und Aktivitätsstatus gegen die Datenbank verifizieren
        $this->assertReviewerAuthorized($dto->reviewerUserId);

        if ($dto->decision === ModuleRequestStatus::PENDING) {
            throw new ValidationException(
                'Bitte wähle Genehmigen oder Ablehnen.',
                ['decision' => 'Bitte wähle Genehmigen oder Ablehnen.']
            );
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            // Atomare Status-Transition (WHERE status = 'pending') zuerst durchführen,
            // damit bei parallelen Freigaben nur ein Request den Zustand ändern kann.
            $this->repository->updateRequestDecision(
                requestId:      $request->id,
                decision:       $dto->decision,
                reviewerUserId: $dto->reviewerUserId,
                comment:        $dto->comment,
                nowUtc:         $now
            );

            if ($dto->decision === ModuleRequestStatus::APPROVED) {
                // Modul-Setting in system_settings persistieren
                $this->repository->setModuleSetting($request->module->value, $request->requestedState, $now);

                $this->auditLogger->log(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerUserId,
                    entityType:  'system_settings',
                    entityId:    $request->id,
                    action:      'module_state_changed',
                    oldValues:   ['module' => $request->module->value, 'enabled' => !$request->requestedState],
                    newValues:   ['module' => $request->module->value, 'enabled' => $request->requestedState, 'approved_by' => $dto->reviewerUserId],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            // Audit-Log für die Entscheidung
            $this->auditLogger->log(new RecordAuditLogDto(
                actorUserId: $dto->reviewerUserId,
                entityType:  'module_activation_request',
                entityId:    $request->id,
                action:      $dto->decision === ModuleRequestStatus::APPROVED ? 'module_state_change_approved' : 'module_state_change_rejected',
                oldValues:   ['status' => ModuleRequestStatus::PENDING->value],
                newValues:   ['status' => $dto->decision->value, 'review_comment' => $dto->comment],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
            self::clearCache();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->repository->findRequestById($request->id)
            ?? throw new DomainException("Freigabeantrag ID #{$request->id} konnte nicht geladen werden.");
    }

    /**
     * Stellt im Service-Layer sicher, dass der Freigeber eines 4AP-Modulantrags
     * ein aktives Benutzerkonto mit System-Admin-Rolle oder `system.settings`-Recht besitzt.
     */
    private function assertReviewerAuthorized(int $reviewerUserId): void
    {
        if ($reviewerUserId <= 0 || $this->userRepository === null) {
            throw new AuthorizationException(
                'Zugriff verweigert: Der Freigeber konnte nicht als autorisierter Benutzer verifiziert werden.'
            );
        }

        $reviewer = $this->userRepository->findById($reviewerUserId);
        if ($reviewer === null || !$reviewer->isActive || $reviewer->isAnonymized) {
            throw new AuthorizationException(
                'Zugriff verweigert: Der Freigeber ist kein aktives Benutzerkonto.'
            );
        }

        if ($reviewer->role->isReadOnly()) {
            throw new AuthorizationException(
                'Zugriff verweigert: Prüfer im Schreibschutz-Modus dürfen keine Moduländerungen freigeben.'
            );
        }

        if ($reviewer->isSystemAdmin()) {
            return;
        }

        $perms = $this->userRepository->findPermissionSlugsByRoleId($reviewer->roleId);
        if (!in_array('system.settings', $perms, true)) {
            throw new AuthorizationException(
                'Zugriff verweigert: Fehlende Berechtigung (system.settings) zur Freigabe von Moduländerungen.'
            );
        }
    }

    /**
     * @return array<ModuleActivationRequest>
     */
    public function getPendingRequests(): array
    {
        return $this->repository?->getPendingRequests() ?? [];
    }

    /**
     * @return array<ModuleActivationRequest>
     */
    public function getAllRequests(int $limit = 50): array
    {
        return $this->repository?->getAllRequests($limit) ?? [];
    }

    /**
     * @return list<array{key: string, label: string, description: string, required_module: ?SystemModule, enabled: bool, is_module_active: bool}>
     */
    public function getDashboardWidgets(): array
    {
        $definitions = [
            [
                'key'             => 'smart_search',
                'label'           => 'Intelligente Schnellsuche & Wissensdatenbank',
                'description'     => 'Ermöglicht Volltext- und Lösungsrecherche direkt auf der Startseite.',
                'required_module' => SystemModule::KNOWLEDGE_BASE,
            ],
            [
                'key'             => 'action_tiles',
                'label'           => 'Aktionskacheln & Direkteinstieg',
                'description'     => 'Große Kacheln zur schnellen Erfassung von Störungen, Anfragen oder Berechtigungen.',
                'required_module' => null,
            ],
            [
                'key'             => 'navigation_tiles',
                'label'           => 'Navigation & Schnellzugriff',
                'description'     => 'Kacheln je Navigationsbereich mit allen für den Benutzer verfügbaren Menüpunkten der Sidebar (F-054).',
                'required_module' => null,
            ],
            [
                'key'             => 'ticket_stats',
                'label'           => 'Ticket-Statistiken (Störungen & Anfragen)',
                'description'     => 'KPI-Zähler für offene Vorfälle, Service Requests und Fristpausen.',
                'required_module' => SystemModule::TICKETING,
            ],
            [
                'key'             => 'irm_stats',
                'label'           => 'Identität & Berechtigungen (IRM-Statistiken)',
                'description'     => 'Übersicht der aktiven und beantragten Berechtigungen sowie Genehmigungen.',
                'required_module' => SystemModule::IRM,
            ],
            [
                'key'             => 'audit_logs',
                'label'           => 'Letzte Protokolleinträge (Audit-Trail)',
                'description'     => 'Revisionssichere Aktivitätsübersicht der letzten Aktionen im System.',
                'required_module' => null,
            ],
        ];

        $results = [];
        foreach ($definitions as $def) {
            $dbVal = $this->repository?->getModuleSetting('dashboard.' . $def['key']);
            $enabled = ($dbVal !== null) ? in_array(strtolower(trim($dbVal)), ['1', 'true', 'yes', 'on'], true) : true;
            $reqModule = $def['required_module'];
            $isModuleActive = ($reqModule === null) || $this->isEnabled($reqModule);

            $results[] = [
                'key'              => $def['key'],
                'label'            => $def['label'],
                'description'      => $def['description'],
                'required_module'  => $reqModule,
                'enabled'          => $enabled,
                'is_module_active' => $isModuleActive,
            ];
        }

        return $results;
    }

    public function setDashboardWidget(string $widgetKey, bool $enabled, int $actorUserId, ?string $ip = null, ?string $ua = null): void
    {
        if ($this->pdo === null || $this->repository === null) {
            throw new DomainException('Datenbank nicht verfügbar.');
        }

        $now = $this->clock->now();
        $this->repository->setModuleSetting('dashboard.' . $widgetKey, $enabled, $now);

        $this->auditLogger?->log(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'system_settings',
            entityId:    0,
            action:      'dashboard_widget_toggled',
            oldValues:   ['widget' => $widgetKey],
            newValues:   ['widget' => $widgetKey, 'enabled' => $enabled],
            ipAddress:   $ip,
            userAgent:   $ua,
        ));

        self::clearCache();
    }

    public function isDashboardWidgetVisible(string $widgetKey): bool
    {
        $widgets = $this->getDashboardWidgets();
        foreach ($widgets as $w) {
            if ($w['key'] === $widgetKey) {
                return $w['enabled'] && $w['is_module_active'];
            }
        }
        return true;
    }

    private function getEnvOverride(SystemModule $module): ?bool
    {
        $val = Env::get($module->envKey());
        if ($val === null || $val === '') {
            return null;
        }

        if (is_bool($val)) {
            return $val;
        }

        $str = strtolower(trim((string) $val));
        if (in_array($str, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($str, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return null;
    }
}
