<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Request;
use App\Core\SystemClock;
use App\Core\UrlSafetyValidator;
use App\DTOs\CaptureSollEntitlementDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\MonitoringAlertDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\InsertAdhocGateDto;
use App\DTOs\Procurement\ProcurementAccessContextDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\Impact;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Enums\Priority;
use App\Enums\ProcurementStatus;
use App\Enums\ScannerIntegrationMode;
use App\Enums\ScannerProviderType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\TicketCreatedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Middleware\MaintenanceModeMiddleware;
use App\Models\AppProcurementRequest;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmEntitlement;
use App\Models\MonitoringApiToken;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VulnerabilityScannerConnector;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\MonitoringTokenRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Repositories\VulnerabilityScannerRepository;
use App\Services\AppProcurementAccessService;
use App\Services\AppProcurementReportingService;
use App\Services\AppProcurementService;
use App\Services\AuditLoggerService;
use App\Services\ImapIngestService;
use App\Services\IrmService;
use App\Services\MonitoringIngestService;
use App\Services\TicketService;
use App\Services\Vulnerability\ScannerAdapterFactory;
use App\Services\Vulnerability\TenableScannerAdapter;
use App\Services\VulnerabilityScannerIngestService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\Wave1FakeStatement')) {
    final class Wave1FakeStatement extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;
        private int $affected;
        /** @var ?callable */
        private $onExecute;

        /**
         * @param list<array<string, mixed>> $rows
         */
        public function __construct(array $rows = [], int $affected = 0, ?callable $onExecute = null)
        {
            $this->rows = array_values($rows);
            $this->affected = $affected;
            $this->onExecute = $onExecute;
        }

        public function execute(?array $params = null): bool
        {
            if ($this->onExecute !== null) {
                $res = ($this->onExecute)($params ?? []);
                if (is_array($res)) {
                    $this->rows = array_values($res);
                }
            }
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                $col = (int) ($args[0] ?? 0);
                return array_map(static function (array $r) use ($col): mixed {
                    $vals = array_values($r);
                    return $vals[$col] ?? null;
                }, $this->rows);
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            $row = $this->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return false;
            }
            $vals = array_values($row);
            return $vals[$column] ?? false;
        }

        public function rowCount(): int
        {
            return $this->affected;
        }
    }
}

if (!class_exists('Tests\Unit\Wave1CapturingPdo')) {
    final class Wave1CapturingPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<string|int, mixed>}> */
        public array $executed = [];
        /** @var ?callable */
        public $handler = null;
        private bool $inTx = false;

        public function __construct(?callable $handler = null)
        {
            $this->handler = $handler;
        }

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function getAttribute(int $attribute): mixed { return 'mysql'; }
        public function lastInsertId(?string $name = null): string|false { return '1'; }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $this->executed[] = ['sql' => $query, 'params' => []];
            if ($this->handler !== null) {
                $res = ($this->handler)($query, []);
                if ($res instanceof PDOStatement) {
                    return $res;
                }
                if (is_array($res)) {
                    return new Wave1FakeStatement($res);
                }
            }
            return new Wave1FakeStatement([]);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $pdo = $this;
            $handler = $this->handler;
            return new Wave1FakeStatement([], 1, static function (array $params) use ($pdo, $query, $handler): array {
                $pdo->executed[] = ['sql' => $query, 'params' => $params];
                if ($handler !== null) {
                    $res = $handler($query, $params);
                    if (is_array($res)) {
                        return $res;
                    }
                }
                return [];
            });
        }
    }
}

/**
 * Sicherheits-Regressionstests für Welle 1 des Sicherheits-Audits (Phase 4):
 * SA-C01, SA-C02, SA-C03, SA-H09, SA-H11, SA-H14, SA-H15, SA-H20, SA-H21, SA-M04.
 */
final class SecurityAuditPhase4Wave1Test
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        echo "⏳ Starte Regressionstests für Sicherheits-Audit Welle 1...\n";

        $this->testSaC01ServiceCenterIsolationAndIdpRevocation();
        $this->testSaC02IrmCampaignPrivilegeEscalationBlocked();
        $this->testSaC03ProcurementConfidentialCenterAndLeadIsolation();
        $this->testSaH09PublicStatusBannersHidePrivateServices();
        $this->testSaH11InboundMailConfidentialThreadAndOpaqueMessageIds();
        $this->testSaH14TenableSsrfAndNoProxyDnsEnforcement();
        $this->testSaH15MonitoringAlertScopeAndDeduplication();
        $this->testSaM04AuthMiddlewareTranslatorAndMaintenanceMfaOidc();
        $this->testSaH20AndH21DeployScriptsAndDockerfileHardening();

        echo "✅ [OK] SecurityAuditPhase4Wave1Test: Alle {$this->assertions} Assertions bestanden.\n";
    }

    private function testSaC01ServiceCenterIsolationAndIdpRevocation(): void
    {
        // Migration 098 synchron in allen 4 Verzeichnissen
        foreach ([
            'database/migrations/098_add_service_center_users_source.sql',
            'database/migrations/mysql/098_add_service_center_users_source.sql',
            'database/migrations/pgsql/098_add_service_center_users_source.sql',
            'database/migrations/sqlsrv/098_add_service_center_users_source.sql',
        ] as $rel) {
            $this->assertTrue(is_file($this->rootDir . '/' . $rel), "Migration 098 vorhanden: {$rel}");
        }

        // 1. ServiceCenterRepository darf KEINEN ldap_group_mappings-Join mehr verwenden
        $pdo = new Wave1CapturingPdo();
        $scRepo = new ServiceCenterRepository($pdo);
        $scRepo->isUserAssignedToCenter(2, 10);
        $scRepo->isUserLeadOfCenter(2, 10);
        $scRepo->findCentersForUser(10);
        $scRepo->findLeadCentersForUser(10);
        $scRepo->findLeadUserIds(2);

        foreach ($pdo->executed as $entry) {
            $this->assertFalse(str_contains(strtolower($entry['sql']), 'ldap_group_mappings'), 'SA-C01: ServiceCenterRepository nutzt keinen ldap_group_mappings-Join mehr');
        }

        // 2. revokeManagedMembershipsNotIn schränkt DELETE strikt auf `source = :source` ein
        $pdo->executed = [];
        $scRepo->revokeManagedMembershipsNotIn(10, 'ldap', [1], [1, 2]);
        $this->assertTrue(count($pdo->executed) === 1, 'SA-C01: revokeManagedMembershipsNotIn führt DELETE aus');
        $deleteSql = $pdo->executed[0]['sql'];
        $deleteParams = $pdo->executed[0]['params'];
        $this->assertTrue(str_contains($deleteSql, '`source` = :source'), 'SA-C01: Widerruf löscht ausschließlich Zeilen mit passendem source (schützt manual)');
        $this->assertSame('ldap', $deleteParams[':source'] ?? null, 'SA-C01: source-Parameter ist ldap');

        // 3. ReportingRepository: kein ldap_group_mappings-Join & Fail-Closed 1=0 bei leerer SC-Liste
        $pdoRep = new Wave1CapturingPdo();
        $repRepo = new ReportingRepository($pdoRep);
        $repRepo->findVisibleServiceCenterIdsForUser(10, false);
        $this->assertFalse(str_contains(strtolower($pdoRep->executed[0]['sql']), 'ldap_group_mappings'), 'SA-C01: ReportingRepository nutzt keinen ldap_group_mappings-Join');

        $pdoRep->executed = [];
        $repRepo->getScopedKpiMetrics([]);
        $kpiSql = $pdoRep->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($kpiSql, '1 = 0'), 'SA-C01: ReportingRepository::getScopedKpiMetrics([]) erzwingt Fail-Closed 1 = 0');
        $this->assertFalse(str_contains($kpiSql, 'service_center_id IS NULL'), 'SA-C01: Kein IS NULL-Fallback mehr bei leerer Allowlist');

        // 4. AppProcurementReportingService: Fail-Closed 1=0 bei leerer Allowlist
        $pdoProc = new Wave1CapturingPdo();
        $procRep = new AppProcurementReportingService(
            $pdoProc,
            new AppProcurementRepository($pdoProc),
            new \App\Repositories\AppProcurementGateRepository($pdoProc),
            new \App\Repositories\AppProcurementBlueprintRepository($pdoProc),
        );
        $procRep->getSummary(new \App\DTOs\Procurement\ProcurementReportingFilterDto(allowedServiceCenterIds: []));
        $procSql = $pdoProc->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($procSql, '1 = 0'), 'SA-C01: AppProcurementReportingService nutzt 1 = 0 statt IS NULL');
    }

    private function testSaC02IrmCampaignPrivilegeEscalationBlocked(): void
    {
        $now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
        $pdo = new Wave1CapturingPdo();

        $campaign = new IrmCertificationCampaign(
            id:           20,
            name:         'Q4 Audit',
            ciId:         10,
            reviewerId:   5,
            deadline:     '2026-12-31',
            status:       IrmCampaignStatus::ACTIVE,
            createdAt:    $now,
            campaignType: IrmCampaignType::COMBINED,
            currentPhase: IrmCampaignPhase::SOLL_SOLL,
        );
        $entitlement = new IrmEntitlement(
            id:                      100,
            ciId:                    10,
            name:                    'ERP Admin',
            identifier:              'erp_admin',
            description:             null,
            riskLevel:               \App\Enums\IrmRiskLevel::HIGH,
            isAutoProvisionable:     true,
            provisioningType:        IrmProvisioningType::LDAP_GROUP,
            provisioningTarget:      'CN=Domain Admins,DC=corp',
            isActive:                true,
            createdAt:               $now,
            updatedAt:               $now,
            provisioningConnectorId: 1,
        );
        $reviewerUser = new User(
            id: 5, roleId: 4, role: UserRole::REQUESTER, roleName: 'Melder',
            username: 'app.owner', email: 'owner@example.org', passwordHash: '',
            firstName: 'App', lastName: 'Owner', department: 'IT', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, roleSlug: 'requester',
        );

        $mockIrmRepo = new class($pdo, $campaign, $entitlement) extends IrmRepository {
            public function __construct(PDO $pdo, private IrmCertificationCampaign $c, private IrmEntitlement $e) { parent::__construct($pdo); }
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $id === 20 ? $this->c : null; }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $id === 100 ? $this->e : null; }
            public function isUserCampaignReviewer(int $campaignId, int $userId): bool { return $campaignId === 20 && $userId === 5; }
            public function findCiOwnerUserId(int $ciId): ?int { return $ciId === 10 ? 5 : null; }
        };
        $mockUserRepo = new class($pdo, $reviewerUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 5 ? $this->u : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['irm.campaigns.review']; }
        };

        $irmService = new IrmService(
            pdo:              $pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($pdo),
            cmdbRepository:   new CmdbRepository($pdo),
            userRepository:   $mockUserRepo,
            auditLogger:      new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
            clock:            new SystemClock(),
        );

        // 1. Nicht-Admin ohne irm.entitlements.manage darf keinen PROVISION-Modus auslösen
        $blockedProvision = false;
        try {
            $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId:       20,
                reviewerId:       5,
                recipientType:    'user',
                entitlementId:    100,
                targetUserId:     6,
                provisionMode:    IrmSollCaptureProvisionMode::PROVISION,
                actorPermissions: ['irm.campaigns.review'],
                actorRoleSlug:    'requester',
            ));
        } catch (AuthorizationException $e) {
            $blockedProvision = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedProvision, 'SA-C02: captureSollEntitlementInCampaign blockiert PROVISION ohne irm.entitlements.manage/irm.admin');

        // 2. Nicht-Admin ohne irm.positions.manage darf keine Stellen-Blueprints ändern
        $blockedPosition = false;
        try {
            $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId:       20,
                reviewerId:       5,
                recipientType:    'position',
                entitlementId:    100,
                targetPositionId: 1,
                provisionMode:    IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
                actorPermissions: ['irm.campaigns.review'],
                actorRoleSlug:    'requester',
            ));
        } catch (AuthorizationException $e) {
            $blockedPosition = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedPosition, 'SA-C02: captureSollEntitlementInCampaign blockiert Stellen-Blueprint-Änderung ohne irm.positions.manage');

        // 3. createEntitlementInCampaign blockiert Auto-Provisioning / LDAP_GROUP
        $blockedAutoProv = false;
        try {
            $irmService->createEntitlementInCampaign(20, 5, new CreateIrmEntitlementDto(
                ciId:                    10,
                name:                    'Evil LDAP Entitlement',
                identifier:              'evil_ldap',
                description:             null,
                riskLevel:               \App\Enums\IrmRiskLevel::HIGH,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::LDAP_GROUP,
                provisioningTarget:      'CN=Domain Admins,DC=corp',
                provisioningConnectorId: 1,
            ));
        } catch (AuthorizationException $e) {
            $blockedAutoProv = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedAutoProv, 'SA-C02: createEntitlementInCampaign lehnt nicht-MANUAL_TICKET / Auto-Provisioning ab');
    }

    private function testSaC03ProcurementConfidentialCenterAndLeadIsolation(): void
    {
        $now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
        $pdo = new Wave1CapturingPdo(static function (string $sql, array $params): array {
            if (str_contains($sql, 'FROM service_centers')) {
                return [['is_confidential' => 1]];
            }
            if (str_contains($sql, 'FROM `users`') || str_contains($sql, 'FROM users')) {
                return [[
                    'id' => 20, 'username' => 'outsider', 'email' => 'out@example.org',
                    'password_hash' => '', 'first_name' => 'Out', 'last_name' => 'Sider',
                    'role_id' => 1, 'role_slug' => 'agent', 'role_name' => 'Agent', 'base_role' => 'agent',
                    'department' => null, 'phone' => null, 'locale' => 'de',
                    'is_active' => 1, 'is_anonymized' => 0, 'must_change_password' => 0,
                    'auth_source' => 'local', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
                ]];
            }
            return [];
        });

        $mockScRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                return $id === 5 ? new ServiceCenter(5, 'secops', 'SEC', 'SecOps Vertraulich', null, null, null, true, true) : null;
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool {
                return $centerId === 5 && in_array($userId, [21, 22], true);
            }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool {
                return $centerId === 5 && $userId === 22;
            }
        };
        $accessService = new AppProcurementAccessService(pdo: $pdo, serviceCenterRepository: $mockScRepo);

        $proc = new AppProcurementRequest(
            id:                     77,
            requestNumber:          'APP#2026-10-17-0001',
            blueprintId:            1,
            title:                  'Vertrauliches SIEM-Tool',
            applicationName:        'SecretSIEM',
            vendorName:             'VendorX',
            targetVersion:          '1.0',
            deploymentModel:        ApplicationDeploymentModel::ON_PREMISE,
            status:                 ProcurementStatus::APPROVED,
            currentStageKey:        null,
            requesterUserId:        99,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        5,
            costCenter:             null,
            estimatedUsersCount:    null,
            estimatedOneTimeCost:   null,
            estimatedAnnualCost:    null,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            $now,
            completedAt:            null,
            createdAt:              $now,
            updatedAt:              $now,
        );

        $outsiderCtx = new ProcurementAccessContextDto(
            userId:               20,
            roleSlug:             'agent',
            matchedRoleSlugs:     ['agent'],
            effectiveUserIds:     [20],
            serviceCenterIds:     [1],
            positionIds:          [],
            isAdmin:              false,
            hasManagePermission:  true,
            leadServiceCenterIds: [],
        );
        $this->assertFalse($accessService->canManageOrLeadProcurement($proc, $outsiderCtx, true), 'SA-C03: Außenstehender ohne SC-Mitgliedschaft wird bei vertraulichem SC blockiert');

        $memberCtx = new ProcurementAccessContextDto(
            userId:               21,
            roleSlug:             'agent',
            matchedRoleSlugs:     ['agent'],
            effectiveUserIds:     [21],
            serviceCenterIds:     [5],
            positionIds:          [],
            isAdmin:              false,
            hasManagePermission:  false,
            leadServiceCenterIds: [],
        );
        $this->assertFalse($accessService->canManageOrLeadProcurement($proc, $memberCtx, true), 'SA-C03: Normales SC-Mitglied ohne Lead/Manage wird bei Lead-Aktion blockiert');

        $leadCtx = new ProcurementAccessContextDto(
            userId:               22,
            roleSlug:             'agent',
            matchedRoleSlugs:     ['agent'],
            effectiveUserIds:     [22],
            serviceCenterIds:     [5],
            positionIds:          [],
            isAdmin:              false,
            hasManagePermission:  false,
            leadServiceCenterIds: [5],
        );
        $this->assertTrue($accessService->canManageOrLeadProcurement($proc, $leadCtx, true), 'SA-C03: Zugeordneter SC-Lead darf Lead-Aktion ausführen');

        // Service-Layer Defense-in-Depth: insertAdhocGate & executeTransition blockieren Outsider direkt
        $mockProcRepo = new class($pdo, $proc) extends AppProcurementRepository {
            public function __construct(PDO $pdo, private AppProcurementRequest $req) { parent::__construct($pdo); }
            public function findById(int $id): ?AppProcurementRequest { return $id === $this->req->id ? $this->req : null; }
        };
        $procService = new AppProcurementService(
            pdo:                   $pdo,
            procurementRepository: $mockProcRepo,
            clock:                 new SystemClock(),
        );

        $blockedAdhoc = false;
        try {
            $procService->insertAdhocGate(new InsertAdhocGateDto(
                procurementId: 77,
                stageKey:      'stage_review',
                gateTitle:     'Injected Gate',
                assigneeType:  'user',
                assigneeValue: '20',
                actorUserId:   20,
            ));
        } catch (AuthorizationException $e) {
            $blockedAdhoc = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedAdhoc, 'SA-C03: AppProcurementService::insertAdhocGate blockiert Nicht-Mitglied auf vertraulichem SC');

        $blockedTransition = false;
        try {
            $procService->executeTransition(new ExecuteProcurementTransitionDto(
                procurementId: 77,
                actorUserId:   20,
            ));
        } catch (AuthorizationException $e) {
            $blockedTransition = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedTransition, 'SA-C03: AppProcurementService::executeTransition blockiert Nicht-Mitglied auf vertraulichem SC');
    }

    private function testSaH09PublicStatusBannersHidePrivateServices(): void
    {
        $pdo = new Wave1CapturingPdo();
        $repo = new StatusPageRepository($pdo);

        $repo->findActivePortalBanners(publicOnly: true);
        $publicSql = $pdo->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($publicSql, 'ms.is_visible_public = 1'), 'SA-H09: publicOnly=true filtert auf ms.is_visible_public = 1');

        $pdo->executed = [];
        $repo->findActivePortalBanners(publicOnly: false);
        $authSql = $pdo->executed[0]['sql'] ?? '';
        $this->assertFalse(str_contains($authSql, 'ms.is_visible_public = 1'), 'SA-H09: publicOnly=false zeigt alle aktiven Banner für eingeloggte Nutzer');

        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/StatusApiController.php');
        $this->assertTrue(str_contains($ctrlSrc, "\$publicOnly = !Session::has('user_id');"), 'SA-H09: StatusApiController übergibt publicOnly anhand Session-Status');
    }

    private function testSaH11InboundMailConfidentialThreadAndOpaqueMessageIds(): void
    {
        // 1. SlaRepository::findTicketIdByMessageReference schließt sla.% im SQL aus
        $pdo = new Wave1CapturingPdo();
        $slaRepo = new SlaRepository($pdo);
        $slaRepo->findTicketIdByMessageReference('<sla-breach-ticket-42@serviceanker.local>');
        $mailQueueSql = '';
        foreach ($pdo->executed as $entry) {
            if (str_contains($entry['sql'], 'FROM `mail_queue`')) {
                $mailQueueSql = $entry['sql'];
            }
        }
        $this->assertTrue(str_contains($mailQueueSql, "NOT LIKE 'sla.%'"), 'SA-H11: SlaRepository schließt interne sla.*-Eskalationsmails vom Thread-Matching aus');

        // 2. QueueNotificationMailListener erzeugt HMAC-signierte, unvorhersagbare Message-IDs
        $now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
        $requester = new User(
            id: 7, roleId: 4, role: UserRole::REQUESTER, roleName: 'Melder',
            username: 'alice', email: 'alice@example.org', passwordHash: '',
            firstName: 'Alice', lastName: 'Requester', department: 'HR', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, roleSlug: 'requester',
        );
        $ticket = new Ticket(
            id: 99, ticketNumber: 'INC-2026-00099', type: TicketType::INCIDENT, catalogItemId: null,
            catalogItemName: null, requesterId: 7, requesterName: 'Alice Requester', requesterDepartment: 'HR',
            assignedAgentId: null, assignedAgentName: null, masterTicketId: null, title: 'Vertraulich',
            description: 'Details', category: 'HR', status: TicketStatus::NEW, impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM, customFields: null,
            resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $now, updatedAt: $now, serviceCenterId: 3,
        );
        $capturedMail = null;
        $mockSlaRepo = new class($pdo, $capturedMail) extends SlaRepository {
            public function __construct(PDO $pdo, public mixed &$captured) { parent::__construct($pdo); }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->captured = $dto;
                return 1;
            }
            public function findTicketIdByMessageReference(string $refMessageId): ?int {
                return ($this->captured instanceof EnqueueMailDto && $refMessageId === $this->captured->messageIdHeader) ? 99 : null;
            }
        };
        $mockUserRepo = new class($pdo, $requester) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === $this->u->id ? $this->u : null; }
            public function findByIdentifier(string $identifier): ?User { return strtolower($identifier) === strtolower($this->u->email) ? $this->u : null; }
        };
        $listener = new QueueNotificationMailListener($mockSlaRepo, $mockUserRepo);
        $listener->handle(new TicketCreatedEvent($ticket, 7, $now));

        $queuedMsgId = $capturedMail instanceof EnqueueMailDto ? (string) $capturedMail->messageIdHeader : '';
        $this->assertTrue($queuedMsgId !== '<ticket-99-created@serviceanker.local>', 'SA-H11: Message-ID ist nicht mehr trivial vorhersagbar');
        $this->assertTrue((bool) preg_match('/^<ticket-99-created-[0-9a-f]{16}@serviceanker\.local>$/', $queuedMsgId), 'SA-H11: Message-ID enthält 16-Hex-HMAC-Tag');

        // 3. ImapIngestService blockiert unbeteiligte Absender bei vertraulichem SC auch über In-Reply-To (Step 2)
        $mockTicketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $id === $this->t->id ? $this->t : null; }
            public function findByTicketNumber(string $ticketNumber): ?Ticket { return $ticketNumber === $this->t->ticketNumber ? $this->t : null; }
        };
        $mockScRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                return $id === 3 ? new ServiceCenter(3, 'hr', 'HR', 'HR Vertraulich', null, null, null, true, true) : null;
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool { return false; }
        };
        /** @var TicketService $mockTicketService */
        $mockTicketService = (new \ReflectionClass(TicketService::class))->newInstanceWithoutConstructor();
        $imap = new ImapIngestService(
            slaRepository:           $mockSlaRepo,
            ticketRepository:        $mockTicketRepo,
            userRepository:          $mockUserRepo,
            ticketService:           $mockTicketService,
            clock:                   new SystemClock(),
            serviceCenterRepository: $mockScRepo,
        );

        $refMatch = new \ReflectionMethod($imap, 'matchExistingTicket');
        $refMatch->setAccessible(true);

        $attackerEmail = new InboundEmailDto(
            messageId:  '<evil-1@attacker.test>',
            inReplyTo:  $queuedMsgId,
            references: null,
            fromEmail:  'attacker@evil.test',
            fromName:   'Attacker',
            subject:    'Re: [INC-2026-00099] Probe',
            bodyText:   'Injected payload',
        );
        $this->assertSame(null, $refMatch->invoke($imap, $attackerEmail), 'SA-H11: Fremder Absender wird bei vertraulichem SC auch über In-Reply-To blockiert');

        $legitEmail = new InboundEmailDto(
            messageId:  '<legit-1@example.org>',
            inReplyTo:  $queuedMsgId,
            references: null,
            fromEmail:  'alice@example.org',
            fromName:   'Alice',
            subject:    'Re: [INC-2026-00099] Rückmeldung',
            bodyText:   'Danke für die Rückmeldung.',
        );
        $matched = $refMatch->invoke($imap, $legitEmail);
        $this->assertTrue($matched instanceof Ticket && $matched->id === 99, 'SA-H11: Primärmelder kann weiterhin auf vertrauliches Ticket antworten');

        // Fail-Closed bei Exception im ServiceCenterRepository
        $brokenScRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter { throw new RuntimeException('DB unavailable'); }
        };
        $imapBroken = new ImapIngestService(
            slaRepository:           $mockSlaRepo,
            ticketRepository:        $mockTicketRepo,
            userRepository:          $mockUserRepo,
            ticketService:           $mockTicketService,
            clock:                   new SystemClock(),
            serviceCenterRepository: $brokenScRepo,
        );
        $this->assertSame(null, $refMatch->invoke($imapBroken, $legitEmail), 'SA-H11: Fail-Closed bei Exception in ServiceCenterRepository');
    }

    private function testSaH14TenableSsrfAndNoProxyDnsEnforcement(): void
    {
        $adapter = new TenableScannerAdapter();
        $now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
        $connector = new VulnerabilityScannerConnector(
            id: 1, name: 'Tenable', providerType: ScannerProviderType::TENABLE,
            integrationMode: ScannerIntegrationMode::PULL, baseUrl: 'http://127.0.0.1:8834',
            authConfigEncrypted: null, apiKeyHash: null, apiKeyPrefix: null, defaultServiceCenterId: 1,
            syncIntervalMinutes: 60, useCorporateProxy: false, verifyTls: true, caCertPath: null,
            autoCreateCi: false, autoCloseEnabled: false, fullScanRequiredClose: true,
            csvMapping: null, isActive: true, lastSyncAt: null, lastSyncStatus: null,
            lastCursor: null, lastError: null,
        );

        $blockedTenable = false;
        try {
            $adapter->testConnection($connector, []);
        } catch (ValidationException) {
            $blockedTenable = true;
        }
        $this->assertTrue($blockedTenable, 'SA-H14: TenableScannerAdapter blockiert Loopback-URL ohne explizite Allowlist');

        $oldProxy = getenv('OUTBOUND_HTTP_PROXY');
        $oldNoProxy = getenv('OUTBOUND_PROXY_NO_PROXY');
        try {
            putenv('OUTBOUND_HTTP_PROXY=http://proxy.corp.example:8080');
            $_ENV['OUTBOUND_HTTP_PROXY'] = 'http://proxy.corp.example:8080';
            putenv('OUTBOUND_PROXY_NO_PROXY=localhost,127.0.0.1,.internal.local');
            $_ENV['OUTBOUND_PROXY_NO_PROXY'] = 'localhost,127.0.0.1,.internal.local';

            $this->assertTrue(UrlSafetyValidator::willUseCorporateProxy('api.vendor.example', true), 'SA-H14: Externe Domain nutzt Proxy');
            $this->assertFalse(UrlSafetyValidator::willUseCorporateProxy('db.internal.local', true), 'SA-H14: NO_PROXY-Host umgeht Proxy -> erzwingt direkte DNS-Prüfung');
            $this->assertFalse(UrlSafetyValidator::willUseCorporateProxy('api.vendor.example', false), 'SA-H14: Deaktivierter Proxy nutzt keinen Proxy');
        } finally {
            if ($oldProxy === false) { putenv('OUTBOUND_HTTP_PROXY'); unset($_ENV['OUTBOUND_HTTP_PROXY']); } else { putenv("OUTBOUND_HTTP_PROXY={$oldProxy}"); $_ENV['OUTBOUND_HTTP_PROXY'] = $oldProxy; }
            if ($oldNoProxy === false) { putenv('OUTBOUND_PROXY_NO_PROXY'); unset($_ENV['OUTBOUND_PROXY_NO_PROXY']); } else { putenv("OUTBOUND_PROXY_NO_PROXY={$oldNoProxy}"); $_ENV['OUTBOUND_PROXY_NO_PROXY'] = $oldNoProxy; }
        }

        $pdo = new Wave1CapturingPdo(static function (string $sql, array $params): array {
            if (str_contains($sql, 'vulnerability_scanner_connectors')) {
                return [[
                    'id' => 2, 'name' => 'Push Scanner', 'provider_type' => 'tenable',
                    'integration_mode' => 'push', 'base_url' => 'http://127.0.0.1:8834',
                    'auth_config_encrypted' => null, 'api_key_hash' => 'abc', 'api_key_prefix' => 'sa_vuln_123',
                    'default_service_center_id' => 1, 'sync_interval_minutes' => 60,
                    'use_corporate_proxy' => 0, 'verify_tls' => 1, 'ca_cert_path' => null,
                    'auto_create_ci' => 0, 'auto_close_enabled' => 0, 'full_scan_required_close' => 1,
                    'csv_mapping_json' => null, 'is_active' => 1, 'last_sync_at' => null,
                    'last_sync_status' => null, 'last_cursor' => null, 'last_error' => null,
                ]];
            }
            return [];
        });
        $scannerRepo = new VulnerabilityScannerRepository($pdo);
        $clock = new SystemClock();
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $advRepo = new \App\Repositories\VulnerabilityAdvisoryRepository($pdo);
        $findRepo = new VulnerabilityFindingRepository($pdo);
        $vulnSvc = (new \ReflectionClass(\App\Services\VulnerabilityService::class))->newInstanceWithoutConstructor();
        $matcherSvc = (new \ReflectionClass(\App\Services\VulnerabilityAssetMatcherService::class))->newInstanceWithoutConstructor();
        $ingestSvc = new VulnerabilityScannerIngestService(
            pdo:                 $pdo,
            scannerRepository:   $scannerRepo,
            advisoryRepository:  $advRepo,
            findingRepository:   $findRepo,
            vulnerabilityService:$vulnSvc,
            assetMatcherService: $matcherSvc,
            adapterFactory:      new ScannerAdapterFactory(),
            auditLogger:         $auditLogger,
            clock:               $clock,
        );
        $blockedPushTest = false;
        try {
            $ingestSvc->testConnectorConnection(2);
        } catch (ValidationException) {
            $blockedPushTest = true;
        }
        $this->assertTrue($blockedPushTest, 'SA-H14: testConnectorConnection lehnt PUSH-Connector ab');

        $blockedPushPull = false;
        try {
            $ingestSvc->pullFromConnector(2);
        } catch (ValidationException) {
            $blockedPushPull = true;
        }
        $this->assertTrue($blockedPushPull, 'SA-H14: pullFromConnector lehnt PUSH-Connector ab');
    }

    private function testSaH15MonitoringAlertScopeAndDeduplication(): void
    {
        $pdo = new Wave1CapturingPdo(static function (string $sql, array $params): array {
            if (str_contains($sql, 'FROM `service_centers`') && str_contains($sql, '`is_confidential`')) {
                $id = (int) ($params[':id'] ?? 0);
                if ($id === 1) {
                    return [['is_confidential' => 0]];
                }
                if ($id === 2) {
                    return [['is_confidential' => 1]];
                }
                return [];
            }
            if (str_contains($sql, 'FROM `service_centers`')) {
                return [['id' => 1]];
            }
            if (str_contains($sql, 'FROM `users`')) {
                return [['id' => 10]];
            }
            return [];
        });

        $createdTickets = [];
        $mockTicketRepo = new class($pdo, $createdTickets) extends TicketRepository {
            public function __construct(PDO $pdo, public array &$store) { parent::__construct($pdo); }
            public function findOpenByExternalAlarmId(string $externalAlarmId, ?int $serviceCenterId = null): ?Ticket {
                foreach ($this->store as $t) {
                    if ($t['alarm'] === $externalAlarmId && ($serviceCenterId === null || $t['sc'] === $serviceCenterId)) {
                        $now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
                        return new Ticket(
                            id: $t['id'], ticketNumber: $t['num'], type: TicketType::INCIDENT, catalogItemId: null,
                            catalogItemName: null, requesterId: 10, requesterName: 'Sys', requesterDepartment: null,
                            assignedAgentId: null, assignedAgentName: null, masterTicketId: null, title: 'Existing',
                            description: 'Desc', category: 'Mon', status: TicketStatus::NEW, impact: Impact::HIGH,
                            urgency: Urgency::HIGH, priority: Priority::P2_HIGH, customFields: null,
                            resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
                            createdAt: $now, updatedAt: $now, serviceCenterId: $t['sc'],
                        );
                    }
                }
                return null;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return $prefix . '#2026-000' . (count($this->store) + 1); }
            public function insertTicket(string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId, string $title, string $description, string $category, TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1): int {
                $id = count($this->store) + 1;
                $this->store[$id] = ['id' => $id, 'num' => $ticketNumber, 'sc' => $serviceCenterId, 'alarm' => '', 'requester_id' => $requesterId];
                return $id;
            }
            public function updateExternalAlarmId(int $ticketId, ?string $externalAlarmId): void { $this->store[$ticketId]['alarm'] = (string) $externalAlarmId; }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int { return 1; }
            public function findById(int $id): ?Ticket { return null; }
        };
        $mockCmdbRepo = new class($pdo) extends CmdbRepository {
            public function findByNameOrHost(string $query): ?\App\Models\ConfigurationItem { return null; }
        };
        $service = new MonitoringIngestService(
            tokenRepository:  new MonitoringTokenRepository($pdo),
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            new SystemClock(),
            pdo:              $pdo,
        );

        $boundToken = MonitoringApiToken::fromDatabaseRow([
            'id' => 1, 'name' => 'IT Token', 'token_hash' => 'h1',
            'default_service_center_id' => 1, 'is_active' => 1,
            'last_used_at' => null, 'created_at' => '2026-10-17 10:00:00',
        ]);
        $unboundToken = MonitoringApiToken::fromDatabaseRow([
            'id' => 2, 'name' => 'Global Token', 'token_hash' => 'h2',
            'default_service_center_id' => null, 'is_active' => 1,
            'last_used_at' => null, 'created_at' => '2026-10-17 10:00:00',
        ]);
        $hrToken = MonitoringApiToken::fromDatabaseRow([
            'id' => 3, 'name' => 'HR Token', 'token_hash' => 'h3',
            'default_service_center_id' => 2, 'is_active' => 1,
            'last_used_at' => null, 'created_at' => '2026-10-17 10:00:00',
        ]);

        $blockedCrossSc = false;
        try {
            $service->ingest(new MonitoringAlertDto('ALM-1', 'Test', 'Desc', 'high', null, null, 2, 'problem'), $boundToken);
        } catch (AuthorizationException $e) {
            $blockedCrossSc = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedCrossSc, 'SA-H15: Gebundener Monitoring-Token blockiert fremde service_center_id');

        $blockedConfSc = false;
        try {
            $service->ingest(new MonitoringAlertDto('ALM-2', 'Test', 'Desc', 'high', null, null, 2, 'problem'), $unboundToken);
        } catch (AuthorizationException $e) {
            $blockedConfSc = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedConfSc, 'SA-H15: Ungebundener Monitoring-Token blockiert vertrauliches Service-Center');

        $resHr = $service->ingest(new MonitoringAlertDto('SHARED-ALARM', 'HR Alarm', 'Desc', 'high', null, null, 2, 'problem'), $hrToken);
        $resIt = $service->ingest(new MonitoringAlertDto('SHARED-ALARM', 'IT Alarm', 'Desc', 'high', null, null, 1, 'problem'), $boundToken);
        $this->assertSame('created', $resHr['action'], 'SA-H15: HR-Token legt eigenen Incident an');
        $this->assertSame('created', $resIt['action'], 'SA-H15: IT-Token dedupliziert NICHT gegen fremden HR-Incident mit gleicher alert_id');
        $this->assertSame(10, $createdTickets[$resIt['ticket_id']]['requester_id'], 'SA-H15: Aktiver Benutzer aus DB statt blindem user_id = 1 verwendet');

        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assertTrue(str_contains($routesSrc, "'/api/v1/inbound/monitoring-alert', [\\App\\Controllers\\Api\\MonitoringAlertApiController::class, 'handle'], ['module:ticketing']"), 'SA-H15: Monitoring-Alert-Route hat module:ticketing Middleware');
        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/MonitoringAlertApiController.php');
        $this->assertTrue(str_contains($ctrlSrc, "RateLimiter::attempt('monitoring_alert_ingest'"), 'SA-H15: MonitoringAlertApiController erzwingt Rate-Limiting');
    }

    private function testSaM04AuthMiddlewareTranslatorAndMaintenanceMfaOidc(): void
    {
        $authMwSrc = (string) file_get_contents($this->rootDir . '/app/Middleware/AuthMiddleware.php');
        $this->assertTrue(str_contains($authMwSrc, 'use App\\Core\\Translator;'), 'SA-M04: AuthMiddleware importiert App\\Core\\Translator');

        $tmpDir = sys_get_temp_dir() . '/sa_wave1_maint_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/storage', 0750, true);
        $flagFile = $tmpDir . '/storage/maintenance.flag';
        file_put_contents($flagFile, json_encode(['reason' => 'Test']));

        $prevUri = $_SERVER['REQUEST_URI'] ?? null;
        $prevMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $mw = new MaintenanceModeMiddleware($flagFile);
            \App\Core\Session::remove('mfa_pending_user_id');
            $_SERVER['REQUEST_METHOD'] = 'GET';

            $_SERVER['REQUEST_URI'] = '/auth/mfa';
            $mfaReq = new Request();
            $this->assertFalse($mw->isAllowed($mfaReq), 'SA-M04: /auth/mfa ohne mfa_pending_user_id bleibt während Wartung gesperrt');

            \App\Core\Session::set('mfa_pending_user_id', 1);
            $this->assertTrue($mw->isAllowed($mfaReq), 'SA-M04: /auth/mfa mit mfa_pending_user_id ist während Wartung erlaubt');

            \App\Core\Session::remove('mfa_pending_user_id');
            $_SERVER['REQUEST_URI'] = '/auth/oidc/redirect';
            $this->assertTrue($mw->isAllowed(new Request()), 'SA-M04: /auth/oidc/redirect während Wartung erlaubt');
            $_SERVER['REQUEST_URI'] = '/auth/oidc/callback';
            $this->assertTrue($mw->isAllowed(new Request()), 'SA-M04: /auth/oidc/callback während Wartung erlaubt');
        } finally {
            if ($prevUri === null) { unset($_SERVER['REQUEST_URI']); } else { $_SERVER['REQUEST_URI'] = $prevUri; }
            if ($prevMethod === null) { unset($_SERVER['REQUEST_METHOD']); } else { $_SERVER['REQUEST_METHOD'] = $prevMethod; }
            @unlink($flagFile);
            @rmdir($tmpDir . '/storage');
            @rmdir($tmpDir);
            $_SESSION = [];
        }
    }

    private function testSaH20AndH21DeployScriptsAndDockerfileHardening(): void
    {
        $deploySh = (string) file_get_contents($this->rootDir . '/deploy.sh');
        $deployPs1 = (string) file_get_contents($this->rootDir . '/deploy.ps1');
        $bareMetal = (string) file_get_contents($this->rootDir . '/app/Services/BareMetalSetupService.php');
        $dockerfile = (string) file_get_contents($this->rootDir . '/Dockerfile');

        $this->assertFalse((bool) preg_match('/-e\s+MYSQL_PWD=/', $deploySh), 'SA-H20: deploy.sh übergibt kein MYSQL_PWD=... mehr in argv');
        $this->assertFalse((bool) preg_match('/-e\s+"?MYSQL_PWD=/', $deployPs1), 'SA-H20: deploy.ps1 übergibt kein MYSQL_PWD=... mehr in argv');
        $this->assertTrue(str_contains($deployPs1, '*S-1-5-18:(F)') && str_contains($deployPs1, '*S-1-5-32-544:(F)'), 'SA-H21: deploy.ps1 schützt .env per locale-unabhängiger SID-ACL');
        $this->assertTrue(str_contains($bareMetal, '*S-1-5-18:(F)') && str_contains($bareMetal, '*S-1-5-32-544:(F)'), 'SA-H21: BareMetalSetupService nutzt locale-unabhängige Windows-SIDs');
        $this->assertTrue(str_contains($dockerfile, 'umask 077') && str_contains($dockerfile, 'chmod 600 /var/www/html/.env'), 'SA-H21: Dockerfile setzt umask 077 und chmod 600 auf .env');
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (erwartet %s, erhalten %s)",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
        $this->assertions++;
    }
}
