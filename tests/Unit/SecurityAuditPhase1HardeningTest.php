<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\LoginRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\MailQueueStatus;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Models\MailQueueItem;
use App\Models\OidcConfig;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\IrmRepository;
use App\Repositories\MailMonitorRepository;
use App\Repositories\OidcConfigRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementAccessService;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\MailMonitorService;
use App\Services\RoleService;
use App\Services\TicketService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(Phase1RecordingPdoStatement::class)) {
    class Phase1RecordingPdoStatement extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         */
        public function __construct(
            private string $sql,
            private Phase1RecordingPdo $pdo,
            array $rows = [],
            private mixed $scalarResult = 0,
        ) {
            $this->rows = $rows;
        }

        public function execute(?array $params = null): bool
        {
            $this->pdo->executed[] = [
                'sql'    => $this->sql,
                'params' => $params ?? [],
            ];
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if ($this->cursor >= count($this->rows)) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchColumn(int $column = 0): mixed
        {
            return $this->scalarResult;
        }

        public function rowCount(): int
        {
            return 1;
        }
    }
}

if (!class_exists(Phase1RecordingPdo::class)) {
    class Phase1RecordingPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<string|int, mixed>}> */
        public array $executed = [];

        /** @var list<array<string, mixed>> */
        public array $nextRows = [];

        public mixed $nextScalar = 0;

        private bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Phase1RecordingPdoStatement($query, $this, $this->nextRows, $this->nextScalar);
        }
    }
}

/**
 * Regressions-Testsuite für Phase 1 des Security-Audits:
 * - CRIT-01: Redaktion sensibler Passwort-Reset-/CSAT-Tokens im Mail-Monitor & Mandantenisolation vertraulicher Center
 * - CRIT-02: 4-Augen-Prinzip Zielbenutzer-Selbstfreigabesperre & Freigeber-Privilegienparität (`RoleService`)
 * - CRIT-03: Hydrierung von `User::$roleSlug`, Schutz vor Admin-Wildcard für Custom-Rollen & Custom-Rollen-MFA-Pflicht
 * - HIGH-13: Container-/Deployment-Härtung (`Dockerfile`, `deploy.sh`, `deploy.ps1`)
 */
final class SecurityAuditPhase1HardeningTest
{
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Security Audit Phase 1 (CRIT-01, CRIT-02, CRIT-03, HIGH-13)...\n";

        $this->testMailMonitorRedactsSensitiveTokensAndMarksSentCleanly();
        $this->testMailMonitorScopedConfidentialCenterIsolation();
        $this->testRoleServiceBlocksTargetSelfApprovalAndUnprivilegedReviewers();
        $this->testUserRoleSlugSeparatesCustomRoleFromAdminWildcard();
        $this->testCustomRoleMfaEnforcementUsesActualRoleSlug();
        $this->testAppProcurementAccessDeniesAdminWildcardForCustomBaseAdminRole();
        $this->testDockerfileAndDeployScriptsProductionHardening();

        echo "✅ [OK] SecurityAuditPhase1HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    // =========================================================================
    // CRIT-01: Mail-Monitor Token-Redaktion & Vertraulichkeits-Isolation
    // =========================================================================

    private function testMailMonitorRedactsSensitiveTokensAndMarksSentCleanly(): void
    {
        $pdo = new Phase1RecordingPdo();
        $now = $this->clock->now();

        $rawResetToken = bin2hex(random_bytes(32));
        $rawCsatToken  = bin2hex(random_bytes(24));

        $resetItem = new MailQueueItem(
            id: 1, ticketId: null, recipientEmail: 'admin@firma.local', recipientName: 'System Admin',
            subject: 'Passwort zurücksetzen', bodyText: "Link: https://itsm.firma.local/password-reset/{$rawResetToken}",
            eventName: 'auth.password_reset', messageIdHeader: '<reset-1@firma.local>', inReplyToHeader: null,
            status: MailQueueStatus::QUEUED, attempts: 0, maxAttempts: 3, lastError: null,
            scheduledAt: $now, sentAt: null, createdAt: $now, serviceCenterId: null,
        );

        $csatItem = new MailQueueItem(
            id: 2, ticketId: 10, recipientEmail: 'kunde@firma.local', recipientName: 'Kunde',
            subject: 'Feedback', bodyText: "Bewerten: https://itsm.firma.local/feedback/{$rawCsatToken}",
            eventName: 'ticket.csat_survey', messageIdHeader: '<csat-1@firma.local>', inReplyToHeader: null,
            status: MailQueueStatus::QUEUED, attempts: 0, maxAttempts: 3, lastError: null,
            scheduledAt: $now, sentAt: null, createdAt: $now, serviceCenterId: 1,
        );

        $normalItem = new MailQueueItem(
            id: 3, ticketId: 10, recipientEmail: 'kunde@firma.local', recipientName: 'Kunde',
            subject: 'Ticket #10 aktualisiert', bodyText: 'Dein Ticket wird bearbeitet.',
            eventName: 'ticket.status_changed', messageIdHeader: '<ticket-1@firma.local>', inReplyToHeader: null,
            status: MailQueueStatus::QUEUED, attempts: 0, maxAttempts: 3, lastError: null,
            scheduledAt: $now, sentAt: null, createdAt: $now, serviceCenterId: 1,
        );

        $monitorRepo = new class($pdo, [$resetItem, $csatItem, $normalItem]) extends MailMonitorRepository {
            /** @param list<MailQueueItem> $items */
            public function __construct(PDO $pdo, private array $items) { parent::__construct($pdo); }
            public function findQueueItems(?MailQueueStatus $status = null, ?int $serviceCenterId = null, ?string $search = null, int $limit = 50, int $offset = 0): array {
                return $this->items;
            }
            public function findQueueItemById(int $id): ?MailQueueItem {
                foreach ($this->items as $item) {
                    if ($item->id === $id) {
                        return $item;
                    }
                }
                return null;
            }
        };

        $service = $this->createMailMonitorService($pdo, $monitorRepo);

        // 1. Bereits im Status QUEUED dürfen sensible Tokens im Mail-Monitor niemals im Klartext erscheinen
        $items = $service->getQueueItems();
        $byId = [];
        foreach ($items as $item) {
            $byId[$item->id] = $item;
        }

        $this->assertFalse(
            str_contains($byId[1]->bodyText, $rawResetToken),
            'Passwort-Reset-Token darf im Mail-Monitor (queued) niemals im Klartext enthalten sein.'
        );
        $this->assertFalse(
            str_contains($byId[2]->bodyText, $rawCsatToken),
            'CSAT-Feedback-Token darf im Mail-Monitor (queued) niemals im Klartext enthalten sein.'
        );
        $this->assertSame(
            'Dein Ticket wird bearbeitet.',
            $byId[3]->bodyText,
            'Reguläre Ticket-Benachrichtigungen bleiben im Mail-Monitor lesbar.'
        );

        // Auch getQueueItem() für Einzelabruf muss redaktieren
        $singleReset = $service->getQueueItem(1);
        $this->assertTrue($singleReset !== null && !str_contains($singleReset->bodyText, $rawResetToken), 'getQueueItem() muss Passwort-Reset-Token redaktieren.');

        // Defense-in-Depth: Selbst ein unbekannter Event-Name mit /password-reset/-URL wird maskiert
        $crafted = new MailQueueItem(
            id: 999, ticketId: null, recipientEmail: 'x@firma.local', recipientName: null,
            subject: 'Custom', bodyText: "Reset: https://itsm.firma.local/password-reset/{$rawResetToken}",
            eventName: 'custom.notification', messageIdHeader: '<c@firma.local>', inReplyToHeader: null,
            status: MailQueueStatus::QUEUED, attempts: 0, maxAttempts: 3, lastError: null,
            scheduledAt: $now, sentAt: null, createdAt: $now,
        );
        $redactedCrafted = MailMonitorService::redactSensitiveBody($crafted);
        $this->assertFalse(
            str_contains($redactedCrafted->bodyText, $rawResetToken),
            'Defense-in-Depth muss /password-reset/-Tokens auch bei unbekanntem Event-Namen maskieren.'
        );

        // 2. SlaRepository::markMailSent() muss body_text für auth.password_reset & ticket.csat_survey via CASE WHEN bereinigen
        $slaRepo = new SlaRepository($pdo);
        $slaRepo->markMailSent(1, $now);

        $this->assertSame(1, count($pdo->executed), 'markMailSent() führt genau ein UPDATE aus.');
        $lastSql = $pdo->executed[0]['sql'];
        $lastParams = $pdo->executed[0]['params'];
        $this->assertTrue(str_contains($lastSql, "auth.password_reset") && str_contains($lastSql, "ticket.csat_survey"), 'markMailSent() muss auth.password_reset und ticket.csat_survey per CASE WHEN redaktieren.');
        $this->assertTrue(str_contains($lastSql, ":redacted_body"), 'markMailSent() muss gebundenen Redaktions-Platzhalter nutzen.');
        $this->assertSame(SlaRepository::REDACTED_MAIL_BODY_PLACEHOLDER, $lastParams[':redacted_body'] ?? null, 'Redaktions-Platzhalter wird als PDO-Parameter übergeben.');
    }

    private function testMailMonitorScopedConfidentialCenterIsolation(): void
    {
        $pdo = new Phase1RecordingPdo();
        $monitorRepo = new MailMonitorRepository($pdo);
        $service = $this->createMailMonitorService($pdo, $monitorRepo);
        $now = $this->clock->now();

        // 1. Teamlead ohne zugeordnete Service-Center -> Fail-Closed (0 Ergebnisse, keine DB-Abfrage)
        $emptyTeamleadItems = $service->getQueueItems(allowedServiceCenterIds: [], includeUnscopedSystemMails: false);
        $this->assertSame([], $emptyTeamleadItems, 'Teamlead ohne Service-Center darf fail-closed keine Queue-Einträge sehen.');
        $this->assertSame(0, $service->countQueueItems(allowedServiceCenterIds: [], includeUnscopedSystemMails: false), 'countQueueItems liefert 0 bei leerer Allowlist.');
        $this->assertSame(0, count($pdo->executed), 'Bei leerer Allowlist wird Fail-Closed ohne SQL-Query abgebrochen.');

        // 2. Teamlead nur für Center 1 -> SQL muss striktes IN (:sc_allow_0) setzen (weder HR noch NULL-System-Mails)
        $service->getQueueItems(allowedServiceCenterIds: [1], includeUnscopedSystemMails: false);
        $tlQuery = end($pdo->executed);
        $this->assertTrue(str_contains($tlQuery['sql'], 'mq.`service_center_id` IN (:sc_allow_0)'), 'Teamlead-Scope erzwingt strikte Positivliste per IN.');
        $this->assertSame(1, $tlQuery['params'][':sc_allow_0'] ?? null, 'Parameter :sc_allow_0 muss Center 1 sein.');
        $this->assertFalse(str_contains($tlQuery['sql'], 'IS NULL'), 'Teamlead-Scope darf keine globalen NULL-System-Mails einschließen.');

        // 3. Benutzer ohne service_center.view_all und nur Mitglied in Center 1 -> SQL muss is_confidential = 0 OR IN (:sc_mem_0) setzen und NULL ausschließen
        $service->getQueueItems(
            restrictConfidential: true,
            memberServiceCenterIds: [1],
            includeUnscopedSystemMails: false,
        );
        $confQuery = end($pdo->executed);
        $this->assertTrue(str_contains($confQuery['sql'], 'COALESCE(sc.`is_confidential`, 0) = 0 OR mq.`service_center_id` IN (:sc_mem_0)'), 'Confidential-Isolation schränkt vertrauliche Service-Center auf Mitglieder ein.');
        $this->assertFalse(str_contains($confQuery['sql'], 'mq.`service_center_id` IS NULL'), 'Ohne includeUnscopedSystemMails bleiben System-Mails ausgeschlossen.');

        // 4. Stats bei leerer Allowlist -> Fail-Closed 0
        $emptyStats = $service->getStats(allowedServiceCenterIds: [], includeUnscopedSystemMails: false);
        $this->assertSame(0, $emptyStats->queuedCount, 'getStats liefert 0 bei leerer Allowlist.');

        // 5. Schreibaktionen (cancelQueueItem): Teamlead darf weder globale System-Mail noch fremdes Center stornieren
        $sysItem = new MailQueueItem(
            id: 20, ticketId: null, recipientEmail: 'admin@firma.local', recipientName: 'Admin',
            subject: 'Reset', bodyText: 'redacted', eventName: 'auth.password_reset',
            messageIdHeader: '<sys@firma.local>', inReplyToHeader: null, status: MailQueueStatus::QUEUED,
            attempts: 0, maxAttempts: 3, lastError: null, scheduledAt: $now, sentAt: null, createdAt: $now,
            serviceCenterId: null,
        );
        $hrItem = new MailQueueItem(
            id: 21, ticketId: 11, recipientEmail: 'hr@firma.local', recipientName: 'HR',
            subject: 'HR', bodyText: 'Vertraulich', eventName: 'ticket.created',
            messageIdHeader: '<hr@firma.local>', inReplyToHeader: null, status: MailQueueStatus::QUEUED,
            attempts: 0, maxAttempts: 3, lastError: null, scheduledAt: $now, sentAt: null, createdAt: $now,
            serviceCenterId: 2,
        );
        $lookupRepo = new class($pdo, [20 => $sysItem, 21 => $hrItem]) extends MailMonitorRepository {
            /** @param array<int, MailQueueItem> $map */
            public function __construct(PDO $pdo, private array $map) { parent::__construct($pdo); }
            public function findQueueItemById(int $id): ?MailQueueItem { return $this->map[$id] ?? null; }
        };
        $scopedWriteService = $this->createMailMonitorService($pdo, $lookupRepo);

        $blockedSysCancel = false;
        try {
            $scopedWriteService->cancelQueueItem(20, 50, 'Test', 'teamlead');
        } catch (ValidationException) {
            $blockedSysCancel = true;
        }
        $this->assertTrue($blockedSysCancel, 'Teamlead darf globale System-Mails (service_center_id=NULL) nicht stornieren.');

        $_SESSION = ['user_id' => 50, 'role_slug' => 'agent', 'permissions' => ['mail_queue.manage']];
        $blockedConfCancel = false;
        try {
            $scopedWriteService->cancelQueueItem(21, 50, 'Test', 'agent');
        } catch (ValidationException) {
            $blockedConfCancel = true;
        }
        $_SESSION = [];
        $this->assertTrue($blockedConfCancel, 'Agent ohne HR-Mitgliedschaft darf vertrauliche Center-2-Mail nicht stornieren.');
    }

    // =========================================================================
    // CRIT-02: 4AP Selbstbeförderung & Freigeber-Privilegienparität
    // =========================================================================

    private function testRoleServiceBlocksTargetSelfApprovalAndUnprivilegedReviewers(): void
    {
        $pdo = new Phase1RecordingPdo();
        $now = $this->clock->now();

        $users = [
            1 => $this->makeUser(1, 1, UserRole::ADMIN, 'admin', 'admin1'),
            2 => $this->makeUser(2, 1, UserRole::ADMIN, 'admin', 'admin2'),
            3 => $this->makeUser(3, 10, UserRole::AGENT, 'role_operator', 'operator1'),
            4 => $this->makeUser(4, 11, UserRole::ADMIN, 'custom_admin_light', 'custom_admin'),
            5 => $this->makeUser(5, 1, UserRole::ADMIN, 'admin', 'inactive_admin', isActive: false),
        ];

        $userPermsByRoleId = [
            1  => ['user.manage', 'role.manage', 'system.settings'],
            10 => ['role.manage', 'user.manage'],
            11 => ['role.manage'], // Custom-Rolle mit base_role=admin, aber KEIN echter System-Admin!
        ];

        $roles = [
            1 => new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $now, ['user.manage', 'role.manage', 'system.settings']),
            5 => new Role(5, 'revisor', 'Revisor', null, true, UserRole::REVISOR, $now, ['audit.view']),
            6 => new Role(6, 'sec_custom', 'Security Custom', null, false, UserRole::AGENT, $now, ['system.settings']),
        ];

        $assignedRole = null;
        $userRepo = new class($pdo, $users, $userPermsByRoleId, $assignedRole) extends UserRepository {
            public function __construct(
                PDO $pdo,
                private array $users,
                private array $perms,
                public ?int &$assignedRoleRef
            ) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->perms[$roleId] ?? []; }
            public function countActiveAdmins(): int { return 2; }
            public function updateUserRole(int $userId, int $roleId, DateTimeImmutable $now): void { $this->assignedRoleRef = $roleId; }
        };

        $roleRepo = new class($pdo, $roles) extends RoleRepository {
            public function __construct(PDO $pdo, private array $roles) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return isset($this->roles[$roleId]) ? $this->roles[$roleId]->permissionSlugs : []; }
            public function assignPermission(int $roleId, int $permissionId): void {}
        };

        $permRepo = new class($pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array { return ['audit.view_ip', 'system.settings', 'role.manage']; }
            public function setDualControlForSlug(string $slug, bool $requiresDualControl): void {}
            public function findIdsBySlugs(array $slugs): array { return [99]; }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($pdo, $audits);

        $makeGrantService = function (PermissionGrantRequest $grant) use ($pdo, $roleRepo, $permRepo, $auditLogger, $userRepo): RoleService {
            $grantRepo = new class($pdo, $grant) extends PermissionGrantRequestRepository {
                public function __construct(PDO $pdo, public PermissionGrantRequest $g) { parent::__construct($pdo); }
                public function findById(int $id): ?PermissionGrantRequest { return $this->g; }
                public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                    $this->g = new PermissionGrantRequest(
                        id: $this->g->id, permissionSlug: $this->g->permissionSlug, roleId: $this->g->roleId,
                        requestedByUserId: $this->g->requestedByUserId, status: $status, reason: $this->g->reason,
                        reviewedByUserId: $reviewerUserId, reviewedAt: $nowUtc, reviewComment: $comment,
                        createdAt: $this->g->createdAt, updatedAt: $nowUtc, grantType: $this->g->grantType,
                        targetUserId: $this->g->targetUserId,
                    );
                }
            };

            return new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo);
        };

        // Fall 1: Ziel-Benutzer (User #3) versucht, eigene Beförderung auf Admin (beantragt von User #1) freizugeben
        $selfTargetGrant = new PermissionGrantRequest(
            id: 501, permissionSlug: null, roleId: 1, requestedByUserId: 1, status: PermissionGrantStatus::PENDING,
            reason: 'Beförderung', reviewedByUserId: null, reviewedAt: null, reviewComment: null,
            createdAt: $now, updatedAt: $now, grantType: PermissionGrantType::ROLE_ASSIGNMENT, targetUserId: 3,
        );
        $blockedSelfTarget = false;
        try {
            $makeGrantService($selfTargetGrant)->decidePermissionGrant(new DecidePermissionGrantDto(501, 3, PermissionGrantStatus::APPROVED));
        } catch (ValidationException $e) {
            $blockedSelfTarget = str_contains($e->getMessage(), 'Vier-Augen-Prinzip verletzt');
        }
        $this->assertTrue($blockedSelfTarget, 'Ziel-Benutzer darf eigene Rollenzuweisung niemals selbst freigeben.');

        // Fall 2: Nicht-Admin mit role.manage (User #3) versucht, fremde Beförderung auf Admin freizugeben -> AuthorizationException
        $otherTargetAdminGrant = new PermissionGrantRequest(
            id: 502, permissionSlug: null, roleId: 1, requestedByUserId: 1, status: PermissionGrantStatus::PENDING,
            reason: 'Beförderung', reviewedByUserId: null, reviewedAt: null, reviewComment: null,
            createdAt: $now, updatedAt: $now, grantType: PermissionGrantType::ROLE_ASSIGNMENT, targetUserId: 4,
        );
        $blockedNonAdminRoleAssign = false;
        try {
            $makeGrantService($otherTargetAdminGrant)->decidePermissionGrant(new DecidePermissionGrantDto(502, 3, PermissionGrantStatus::APPROVED));
        } catch (AuthorizationException) {
            $blockedNonAdminRoleAssign = true;
        }
        $this->assertTrue($blockedNonAdminRoleAssign, 'Nicht-Admin mit role.manage darf keine Admin-Rollenzuweisung freigeben.');

        // Fall 3: Custom-Rolle mit base_role=admin (User #4, roleSlug=custom_admin_light) versucht, DUAL_CONTROL_REMOVAL freizugeben -> BLOCKIERT
        $dcRemovalGrant = new PermissionGrantRequest(
            id: 503, permissionSlug: 'role.manage', roleId: null, requestedByUserId: 1, status: PermissionGrantStatus::PENDING,
            reason: 'Lockerung', reviewedByUserId: null, reviewedAt: null, reviewComment: null,
            createdAt: $now, updatedAt: $now, grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL,
        );
        $blockedCustomAdminDcRemoval = false;
        try {
            $makeGrantService($dcRemovalGrant)->decidePermissionGrant(new DecidePermissionGrantDto(503, 4, PermissionGrantStatus::APPROVED));
        } catch (AuthorizationException) {
            $blockedCustomAdminDcRemoval = true;
        }
        $this->assertTrue($blockedCustomAdminDcRemoval, 'Custom-Rolle mit base_role=admin (nicht System-Admin) darf DUAL_CONTROL_REMOVAL nicht freigeben.');

        // Fall 4: Nicht-Admin mit role.manage (User #3) versucht, 4AP-Permission audit.view_ip freizugeben -> BLOCKIERT
        $permGrant = new PermissionGrantRequest(
            id: 504, permissionSlug: 'audit.view_ip', roleId: 6, requestedByUserId: 1, status: PermissionGrantStatus::PENDING,
            reason: 'IP-Einsicht', reviewedByUserId: null, reviewedAt: null, reviewComment: null,
            createdAt: $now, updatedAt: $now, grantType: PermissionGrantType::PERMISSION,
        );
        $blockedNonAdminPerm = false;
        try {
            $makeGrantService($permGrant)->decidePermissionGrant(new DecidePermissionGrantDto(504, 3, PermissionGrantStatus::APPROVED));
        } catch (AuthorizationException) {
            $blockedNonAdminPerm = true;
        }
        $this->assertTrue($blockedNonAdminPerm, 'Nicht-Admin mit role.manage darf 4AP-Recht audit.view_ip nicht freigeben.');

        // Fall 5: Deaktivierter Admin (User #5) darf keinen Antrag freigeben -> BLOCKIERT
        $blockedInactive = false;
        try {
            $makeGrantService($otherTargetAdminGrant)->decidePermissionGrant(new DecidePermissionGrantDto(502, 5, PermissionGrantStatus::APPROVED));
        } catch (AuthorizationException) {
            $blockedInactive = true;
        }
        $this->assertTrue($blockedInactive, 'Deaktivierter Admin darf keine 4AP-Anträge entscheiden.');

        // Fall 6: Echter zweiter aktiver System-Admin (User #2) darf fremde Beförderung (Target #4) sauber freigeben
        $approved = $makeGrantService($otherTargetAdminGrant)->decidePermissionGrant(new DecidePermissionGrantDto(502, 2, PermissionGrantStatus::APPROVED, 'Geprüft'));
        $this->assertSame(PermissionGrantStatus::APPROVED, $approved->status, 'Echter zweiter System-Admin darf fremden 4AP-Antrag genehmigen.');
        $this->assertSame(1, $assignedRole, 'Rolle 1 wurde nach echter Zweit-Admin-Freigabe zugewiesen.');
    }

    // =========================================================================
    // CRIT-03: User::$roleSlug, Admin-Wildcard-Schutz & Custom-Rollen-MFA
    // =========================================================================

    private function testUserRoleSlugSeparatesCustomRoleFromAdminWildcard(): void
    {
        $row = [
            'id' => 77,
            'role_id' => 11,
            'role_slug' => 'custom_admin_light',
            'role_name' => 'Eingeschränkter Admin',
            'base_role' => 'admin',
            'username' => 'lightadmin',
            'email' => 'light@firma.local',
            'password_hash' => password_hash('SicheresPasswort123!', PASSWORD_BCRYPT),
            'first_name' => 'Light',
            'last_name' => 'Admin',
            'is_active' => 1,
            'is_anonymized' => 0,
            'created_at' => '2026-12-01 00:00:00',
            'updated_at' => '2026-12-01 00:00:00',
        ];

        $user = UserRepository::hydrateUser($row);
        $this->assertSame(UserRole::ADMIN, $user->role, 'Basisrolle bleibt UserRole::ADMIN.');
        $this->assertSame('custom_admin_light', $user->roleSlug, 'Echter Rollen-Slug muss auf User::$roleSlug hydriert werden.');
        $this->assertFalse($user->isSystemAdmin(), 'Custom-Rolle mit base_role=admin ist KEIN eingebauter System-Admin.');

        // AuthMiddleware muss role_slug auf den echten Slug setzen -> Session::hasPermission() darf KEINE Admin-Wildcard gewähren!
        $pdo = new Phase1RecordingPdo();
        $userRepo = new class($pdo, $user) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === $this->u->id ? $this->u : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.view.all']; }
        };

        $_SESSION = [
            'user_id' => 77,
            'role_slug' => 'admin',
            'base_role' => 'admin',
            'permissions' => [],
        ];

        $middleware = new AuthMiddleware($userRepo);
        $calledNext = false;
        $middleware->handle(new Request(), static function () use (&$calledNext): void {
            $calledNext = true;
        });

        $this->assertTrue($calledNext, 'AuthMiddleware lässt aktiven Benutzer passieren.');
        $this->assertSame('custom_admin_light', Session::get('role_slug'), 'AuthMiddleware schreibt echten roleSlug in Session.');
        $this->assertSame('admin', Session::get('base_role'), 'AuthMiddleware behält base_role getrennt.');
        $this->assertSame('custom_admin_light', Session::get('user')['role_slug'] ?? null, 'Session::get(user) wird live mitaktualisiert.');
        $this->assertTrue(Session::hasPermission('ticket.view.all'), 'Explizit zugewiesenes Recht bleibt erlaubt.');
        $this->assertFalse(Session::hasPermission('system.settings'), 'Custom-Rolle mit base_role=admin darf KEINE Admin-Wildcard auf system.settings erhalten.');
        $this->assertFalse(Session::hasPermission('user.manage'), 'Custom-Rolle mit base_role=admin darf KEINE Admin-Wildcard auf user.manage erhalten.');

        $_SESSION = [];
    }

    private function testCustomRoleMfaEnforcementUsesActualRoleSlug(): void
    {
        $pdo = new Phase1RecordingPdo();
        $passwordHash = password_hash('GeheimesPasswort123!', PASSWORD_BCRYPT);

        $secOfficer = $this->makeUser(
            id: 88,
            roleId: 12,
            role: UserRole::AGENT,
            roleSlug: 'sec_officer',
            username: 'secofficer',
            passwordHash: $passwordHash,
            totpEnabled: false,
        );

        $normalAgent = $this->makeUser(
            id: 89,
            roleId: 2,
            role: UserRole::AGENT,
            roleSlug: 'agent',
            username: 'normalagent',
            passwordHash: $passwordHash,
            totpEnabled: false,
        );

        $userRepo = new class($pdo, [$secOfficer, $normalAgent]) extends UserRepository {
            /** @param list<User> $list */
            public function __construct(PDO $pdo, private array $list) { parent::__construct($pdo); }
            public function findByIdentifier(string $identifier): ?User {
                foreach ($this->list as $u) {
                    if ($u->username === $identifier || $u->email === $identifier) {
                        return $u;
                    }
                }
                return null;
            }
            public function findById(int $id): ?User {
                foreach ($this->list as $u) {
                    if ($u->id === $id) {
                        return $u;
                    }
                }
                return null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work']; }
            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $nowUtc): void {}
        };

        $oidcRepo = new class($pdo) extends OidcConfigRepository {
            public function get(): ?OidcConfig {
                return new OidcConfig(
                    id: 1,
                    isEnabled: true,
                    providerName: 'SSO',
                    discoveryUrl: 'https://idp.example.test/.well-known/openid-configuration',
                    clientId: 'sa',
                    clientSecretEncrypted: '',
                    scopes: 'openid profile email',
                    claimMapping: [],
                    defaultRoleId: 3,
                    defaultRoleName: 'Requester',
                    enforceMfaRoles: ['sec_officer'],
                    createdAt: new DateTimeImmutable('2026-12-01 00:00:00'),
                    updatedAt: new DateTimeImmutable('2026-12-01 00:00:00'),
                );
            }
        };

        $audits = [];
        $authService = new AuthService(
            pdo:                  $pdo,
            userRepository:       $userRepo,
            auditLogger:          $this->createMockAuditLogger($pdo, $audits),
            clock:                $this->clock,
            ldapAuthService:      null,
            oidcConfigRepository: $oidcRepo,
        );

        $resOfficer = $authService->authenticate(new LoginRequestDto('secofficer', 'GeheimesPasswort123!', '127.0.0.1', 'Test'));
        $this->assertTrue(!empty($resOfficer['mfa_required']), 'Custom-Rolle sec_officer in enforce_mfa_roles muss MFA beim Login erzwingen.');

        $resAgent = $authService->authenticate(new LoginRequestDto('normalagent', 'GeheimesPasswort123!', '127.0.0.1', 'Test'));
        $this->assertTrue(empty($resAgent['mfa_required']), 'Standardrolle agent ohne Eintrag in enforce_mfa_roles darf nicht fälschlich MFA erzwingen.');
    }

    private function testAppProcurementAccessDeniesAdminWildcardForCustomBaseAdminRole(): void
    {
        $pdo = new Phase1RecordingPdo();
        $now = $this->clock->now();

        $customAdminUser = $this->makeUser(44, 11, UserRole::ADMIN, 'custom_admin_light', 'custom_admin_proc');
        $customAdminRole = new Role(11, 'custom_admin_light', 'Custom Admin Light', null, false, UserRole::ADMIN, $now, []);

        $userRepo = new class($pdo, $customAdminUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === $this->u->id ? $this->u : null; }
        };
        $roleRepo = new class($pdo, $customAdminRole) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $r) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $id === $this->r->id ? $this->r : null; }
        };
        $deputyRepo = new class($pdo) extends UserDeputyRepository {
            public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = true): array { return []; }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function findCentersForUser(int $userId): array { return []; }
        };
        $irmRepo = new class($pdo) extends IrmRepository {
            public function findUserPositions(int $userId, bool $activeOnly = true): array { return []; }
        };

        $accessService = new AppProcurementAccessService(
            pdo:                     $pdo,
            userRepository:          $userRepo,
            roleRepository:          $roleRepo,
            serviceCenterRepository: $scRepo,
            irmRepository:           $irmRepo,
            userDeputyRepository:    $deputyRepo,
            clock:                   $this->clock,
        );
        $ctx = $accessService->buildContext(44, 'custom_admin_light', []);

        $this->assertFalse($ctx->isAdmin, 'Custom-Rolle mit base_role=admin darf in AppProcurementAccessService kein isAdmin erhalten.');
        $this->assertFalse($ctx->hasManagePermission, 'Custom-Rolle ohne procurement.manage darf kein hasManagePermission erhalten.');
        $this->assertFalse($ctx->hasViewAllPermission, 'Custom-Rolle ohne procurement.view.all darf kein hasViewAllPermission erhalten.');
        $this->assertFalse(in_array('admin', $ctx->matchedRoleSlugs, true), 'matchedRoleSlugs darf keinen System-Admin-Slug für Custom-Rollen enthalten.');
    }

    // =========================================================================
    // HIGH-13: Dockerfile, deploy.sh & deploy.ps1 Härtungs-Invarianten
    // =========================================================================

    private function testDockerfileAndDeployScriptsProductionHardening(): void
    {
        $root = dirname(__DIR__, 2);
        $dockerfile = (string) file_get_contents($root . '/Dockerfile');
        $deploySh   = (string) file_get_contents($root . '/deploy.sh');
        $deployPs1  = (string) file_get_contents($root . '/deploy.ps1');

        // Dockerfile: keine www-data-Eigentümerschaft für PHP-INI oder Entrypoint, kein sed -i auf serviceanker.ini, keine Shell-Interpolation in php -r
        $this->assertFalse(str_contains($dockerfile, 'chown www-data:www-data /usr/local/etc/php/conf.d/serviceanker.ini'), 'Dockerfile darf serviceanker.ini nicht www-data übereignen.');
        $this->assertFalse(str_contains($dockerfile, 'chown www-data:www-data /usr/local/bin/serviceanker-entrypoint.sh'), 'Dockerfile darf Entrypoint-Skript nicht www-data übereignen.');
        $this->assertTrue(str_contains($dockerfile, 'chown root:root /usr/local/etc/php/conf.d/serviceanker.ini'), 'Dockerfile muss serviceanker.ini root:root zuweisen.');
        $this->assertTrue(str_contains($dockerfile, 'chown root:root /usr/local/bin/serviceanker-entrypoint.sh'), 'Dockerfile muss Entrypoint-Skript root:root zuweisen.');
        $this->assertFalse(str_contains($dockerfile, 'sed -i "s/^display_errors'), 'Dockerfile darf display_errors nicht per Laufzeit-sed in INI schreiben.');
        $this->assertTrue(str_contains($dockerfile, 'getenv("DB_H")'), 'Dockerfile DB-Socket-Check muss getenv() statt Shell-Interpolation in php -r nutzen.');
        $this->assertTrue(str_contains($dockerfile, 'local|dev|development|testing'), 'Dockerfile muss Fail-Closed außerhalb local|dev|development|testing erzwingen.');

        // deploy.sh & deploy.ps1: Produktionsmodus nutzt docker-compose.prod.yml und keine -p Passwörter auf CLI-Argv
        $this->assertTrue(str_contains($deploySh, '-f docker-compose.yml -f docker-compose.prod.yml'), 'deploy.sh muss im Produktivbetrieb docker-compose.prod.yml aktivieren.');
        $this->assertFalse(str_contains($deploySh, '-p"${NEW_DB_PASSWORD}_root"'), 'deploy.sh darf MySQL-Passwörter nicht über -p auf der Prozesszeile übergeben.');
        $this->assertTrue(str_contains($deployPs1, '"-f", "docker-compose.yml", "-f", "docker-compose.prod.yml"'), 'deploy.ps1 muss im Produktivbetrieb docker-compose.prod.yml aktivieren.');
        $this->assertFalse(str_contains($deployPs1, '"-p$($script:NewDbPassword)"'), 'deploy.ps1 darf MySQL-Passwörter nicht über -p auf der Prozesszeile übergeben.');
    }

    // =========================================================================
    // Hilfsmethoden
    // =========================================================================

    private function createMailMonitorService(PDO $pdo, MailMonitorRepository $monitorRepo): MailMonitorService
    {
        $audits = [];
        $auditLogger = $this->createMockAuditLogger($pdo, $audits);
        $now = $this->clock->now();

        $scRepo = new class($pdo, $now) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter {
                if ($id === 1) return new ServiceCenter(1, 'it', 'IT', 'IT Service Desk', null, null, null, false, true, $this->now, $this->now);
                if ($id === 2) return new ServiceCenter(2, 'hr', 'HR', 'Personal (Vertraulich)', null, null, null, true, true, $this->now, $this->now);
                return null;
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool {
                return $userId === 50 ? $centerId === 1 : true;
            }
            public function findCentersForUser(int $userId): array {
                return $userId === 50 ? [$this->findById(1)] : [$this->findById(1), $this->findById(2)];
            }
        };

        $ticketService = (new \ReflectionClass(TicketService::class))->newInstanceWithoutConstructor();
        $ticketRepo = new TicketRepository($pdo);
        $userRepo = new UserRepository($pdo);

        return new MailMonitorService(
            monitorRepository:       $monitorRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            pdo:                     $pdo,
            ticketService:           $ticketService,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            serviceCenterRepository: $scRepo,
        );
    }

    private function makeUser(
        int $id,
        int $roleId,
        UserRole $role,
        string $roleSlug,
        string $username,
        bool $isActive = true,
        string $passwordHash = 'hash',
        bool $totpEnabled = false,
    ): User {
        $now = $this->clock->now();
        return new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            ucfirst($roleSlug),
            username:            $username,
            email:               "{$username}@firma.local",
            passwordHash:        $passwordHash,
            firstName:           ucfirst($username),
            lastName:            'Tester',
            department:          'IT',
            phone:               null,
            isActive:            $isActive,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            totpEnabled:         $totpEnabled,
            roleSlug:            $roleSlug,
        );
    }

    /**
     * @param array<int, RecordAuditLogDto> $audits
     */
    private function createMockAuditLogger(PDO $pdo, array &$audits): AuditLoggerService
    {
        $repo = new class($pdo, $audits) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$ref) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->ref[] = $dto;
                return count($this->ref);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = is_scalar($expected) ? (string) $expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string) $actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SecurityAuditPhase1HardeningTest())->runAll();
}
