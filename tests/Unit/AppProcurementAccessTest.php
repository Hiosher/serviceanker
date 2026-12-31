<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\UserRole;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Models\UserDeputy;
use App\Models\UserPosition;
use App\Repositories\IrmRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementAccessService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für AppProcurementAccessService und gate-basierte Akten-Autorisierung (F-046):
 * - Einzeluser, Custom Role & Base Role, Service-Center, organisatorische Stelle (IRM),
 *   aktive/inaktive Stellvertretungen (`user_deputies`), DRAFT-Ausschluss,
 *   übersprungene Gates (`skipped_by_condition`) sowie Multi-DBMS-SQL-Prädikate.
 */
class AppProcurementAccessTest
{
    private AppProcurementAccessService $accessService;
    private int $assertions = 0;
    private DateTimeImmutable $fixedNow;

    public function runAll(): void
    {
        $this->setUp();
        $this->testSingleUserGateAccessAndDraftExclusion();
        $this->testCustomRoleAndBaseRoleGateAccess();
        $this->testServiceCenterGateAccess();
        $this->testOrganizationalPositionGateAccess();
        $this->testActiveDeputyInheritsUserAndPositionGateAccess();
        $this->testSkippedGateDoesNotGrantAccess();
        $this->testBuildGateAccessSqlClauseUniqueNamedParams();

        echo "[OK] AppProcurementAccessTest: Alle {$this->assertions} Assertions bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function setUp(): void
    {
        $this->fixedNow = new DateTimeImmutable('2026-11-26 10:00:00', new DateTimeZone('UTC'));
        $pdo = new class extends PDO {
            public function __construct() {}
        };

        $now = $this->fixedNow;

        $roles = [
            1 => new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $now),
            2 => new Role(2, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $now),
            3 => new Role(3, 'requester', 'Antragsteller', null, true, UserRole::REQUESTER, $now),
            4 => new Role(4, 'datenschutz', 'Datenschutz', null, false, UserRole::REQUESTER, $now),
            5 => new Role(5, 'it_specialist', 'IT-Spezialist', null, false, UserRole::AGENT, $now),
        ];

        $makeUser = static fn(int $id, int $roleId, UserRole $role, string $username): User => new User(
            id: $id,
            roleId: $roleId,
            role: $role,
            roleName: $roles[$roleId]->name,
            username: $username,
            email: $username . '@example.test',
            passwordHash: 'x',
            firstName: ucfirst($username),
            lastName: 'Test',
            department: 'IT',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $users = [
            1  => $makeUser(1, 3, UserRole::REQUESTER, 'requester1'),
            2  => $makeUser(2, 3, UserRole::REQUESTER, 'single_reviewer'),
            3  => $makeUser(3, 4, UserRole::REQUESTER, 'dsb_user'),
            4  => $makeUser(4, 5, UserRole::AGENT, 'itspec_user'),
            5  => $makeUser(5, 3, UserRole::REQUESTER, 'sc_member'),
            6  => $makeUser(6, 3, UserRole::REQUESTER, 'pos_holder'),
            7  => $makeUser(7, 3, UserRole::REQUESTER, 'deputy_active'),
            8  => $makeUser(8, 3, UserRole::REQUESTER, 'deputy_expired'),
            9  => $makeUser(9, 3, UserRole::REQUESTER, 'outsider'),
            10 => $makeUser(10, 3, UserRole::REQUESTER, 'expired_pos_user'),
        ];

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private readonly array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
        };

        $roleRepo = new class($pdo, $roles) extends RoleRepository {
            /** @param array<int, Role> $roles */
            public function __construct(PDO $pdo, private readonly array $roles) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
        };

        $sc50 = new ServiceCenter(
            id: 50,
            slug: 'it-betrieb',
            codePrefix: 'ITB',
            name: 'IT-Betrieb',
            isActive: true,
            createdAt: $now,
            updatedAt: $now,
        );

        $scRepo = new class($pdo, [5 => [$sc50]], [50 => $sc50]) extends ServiceCenterRepository {
            /**
             * @param array<int, list<ServiceCenter>> $map
             * @param array<int, ServiceCenter> $byId
             */
            public function __construct(PDO $pdo, private readonly array $map, private readonly array $byId) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->byId[$id] ?? null; }
            public function findCentersForUser(int $userId): array { return $this->map[$userId] ?? []; }
        };

        $pos6 = new UserPosition(
            id: 1,
            userId: 6,
            positionId: 12,
            isPrimary: true,
            validFrom: '2026-01-01',
            validUntil: null,
            createdAt: $now,
            positionName: 'Leitung IT-Sicherheit',
            positionCode: 'POS-ISB',
            department: 'IT',
        );

        $irmRepo = new class($pdo, [6 => [$pos6]]) extends IrmRepository {
            /** @param array<int, list<UserPosition>> $map */
            public function __construct(PDO $pdo, private readonly array $map) { parent::__construct($pdo); }
            public function findUserPositions(int $userId, bool $onlyActive = false): array { return $this->map[$userId] ?? []; }
        };

        $deputiesByDeputy = [
            7 => [
                new UserDeputy(1, 2, 7, '2026-11-01', '2026-12-31', true, $now, $now),
                new UserDeputy(2, 6, 7, '2026-11-01', '2026-12-31', true, $now, $now),
            ],
            8 => [
                new UserDeputy(3, 2, 8, '2026-01-01', '2026-02-01', true, $now, $now),
            ],
        ];

        $deputyRepo = new class($pdo, $deputiesByDeputy) extends UserDeputyRepository {
            /** @param array<int, list<UserDeputy>> $map */
            public function __construct(PDO $pdo, private readonly array $map) { parent::__construct($pdo); }
            public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = false): array
            {
                return $this->map[$deputyUserId] ?? [];
            }
        };

        $fixedClock = new readonly class($this->fixedNow) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };

        $this->accessService = new AppProcurementAccessService(
            pdo:                     $pdo,
            userRepository:          $userRepo,
            roleRepository:          $roleRepo,
            serviceCenterRepository: $scRepo,
            irmRepository:           $irmRepo,
            userDeputyRepository:    $deputyRepo,
            clock:                   $fixedClock,
        );
    }

    private function makeProcurement(int $id, ProcurementStatus $status, int $requesterUserId = 1): AppProcurementRequest
    {
        return new AppProcurementRequest(
            id: $id,
            requestNumber: 'APP-2026-000' . $id,
            blueprintId: 1,
            title: 'Test Beschaffung #' . $id,
            applicationName: 'App #' . $id,
            vendorName: 'Vendor',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            status: $status,
            currentStageKey: 'stage_1',
            requesterUserId: $requesterUserId,
            businessOwnerUserId: null,
            technicalOwnerUserId: null,
            serviceCenterId: 50,
            costCenter: null,
            estimatedUsersCount: 10,
            estimatedOneTimeCost: null,
            estimatedAnnualCost: null,
            currency: 'EUR',
            intakeData: [],
            blueprintSnapshot: [],
            finalDecisionSummary: null,
            compiledConditionsText: null,
            linkedCmdbCiId: null,
            linkedContractId: null,
            linkedLicenseId: null,
            linkedChangeTicketId: null,
            finalPdfStoragePath: null,
            finalPdfSha256: null,
            submittedAt: $status === ProcurementStatus::DRAFT ? null : $this->fixedNow,
            completedAt: null,
            createdAt: $this->fixedNow,
            updatedAt: $this->fixedNow,
        );
    }

    private function makeGate(
        int $id,
        int $procurementId,
        string $assigneeType,
        string $assigneeValue,
        ProcurementGateStatus $status = ProcurementGateStatus::PENDING,
    ): AppProcurementGateInstance {
        return new AppProcurementGateInstance(
            id: $id,
            procurementId: $procurementId,
            stageKey: 'stage_1',
            stageTitle: 'Prüfung',
            stageOrder: 1,
            gateKey: 'gate_' . $id,
            gateTitle: 'Gate #' . $id,
            gateOrder: 1,
            dependsOnGateKeys: [],
            assigneeType: $assigneeType,
            assigneeValue: $assigneeValue,
            status: $status,
            formSchema: [],
            formData: [],
            conditionsText: null,
            decisionComment: null,
            aiAssisted: false,
            aiSourceAttachmentIds: [],
            decidedByUserId: null,
            onBehalfOfUserId: null,
            activatedAt: $this->fixedNow,
            decidedAt: null,
            createdAt: $this->fixedNow,
            updatedAt: $this->fixedNow,
        );
    }

    private function testSingleUserGateAccessAndDraftExclusion(): void
    {
        $ctxSingle   = $this->accessService->buildContext(2, 'requester', []);
        $ctxOutsider = $this->accessService->buildContext(9, 'requester', []);

        $procInReview = $this->makeProcurement(100, ProcurementStatus::IN_REVIEW);
        $procDraft    = $this->makeProcurement(101, ProcurementStatus::DRAFT);

        $gateLocked   = $this->makeGate(1, 100, 'user', '2', ProcurementGateStatus::LOCKED);
        $gateApproved = $this->makeGate(2, 100, 'user', '2', ProcurementGateStatus::APPROVED);
        $gateDraft    = $this->makeGate(3, 101, 'user', '2', ProcurementGateStatus::LOCKED);

        $this->assert(
            $this->accessService->canViewProcurement($procInReview, [$gateLocked], $ctxSingle),
            'Einzeluser darf eingereichte Akte auch bei noch wartendem (LOCKED) Gate öffnen'
        );
        $this->assert(
            $this->accessService->canViewProcurement($procInReview, [$gateApproved], $ctxSingle),
            'Einzeluser darf eingereichte Akte auch nach Gate-Entscheidung (APPROVED) öffnen'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($procDraft, [$gateDraft], $ctxSingle),
            'Einzeluser darf Entwurf (DRAFT) trotz Gate-Zuweisung NICHT öffnen'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($procInReview, [$gateLocked], $ctxOutsider),
            'Unbeteiligter Benutzer darf Akte NICHT öffnen'
        );
    }

    private function testCustomRoleAndBaseRoleGateAccess(): void
    {
        $ctxDsb    = $this->accessService->buildContext(3, 'requester', []);
        $ctxItSpec = $this->accessService->buildContext(4, 'agent', []);
        $ctxOut    = $this->accessService->buildContext(9, 'requester', []);

        $proc = $this->makeProcurement(102, ProcurementStatus::IN_REVIEW);
        $gateCustomRole = $this->makeGate(10, 102, 'role', 'datenschutz', ProcurementGateStatus::PENDING);
        $gateBaseRole   = $this->makeGate(11, 102, 'role', 'agent', ProcurementGateStatus::PENDING);

        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gateCustomRole], $ctxDsb),
            'Benutzer mit Custom Role datenschutz muss Akte mit role=datenschutz öffnen können'
        );
        $this->assert(
            $this->accessService->isAuthorizedForGate($gateCustomRole, $proc, $ctxDsb),
            'Benutzer mit Custom Role datenschutz muss für sein Gate autorisiert sein'
        );
        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gateBaseRole], $ctxItSpec),
            'Benutzer mit Custom Role (base_role=agent) muss Akte mit role=agent öffnen können'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($proc, [$gateCustomRole], $ctxOut),
            'Benutzer ohne Custom Role datenschutz darf Akte nicht öffnen'
        );
    }

    private function testServiceCenterGateAccess(): void
    {
        $ctxScMember = $this->accessService->buildContext(5, 'requester', []);
        $ctxOutsider = $this->accessService->buildContext(9, 'requester', []);

        $proc = $this->makeProcurement(103, ProcurementStatus::IN_REVIEW);
        $gateSc = $this->makeGate(20, 103, 'service_center', '50', ProcurementGateStatus::PENDING);

        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gateSc], $ctxScMember),
            'Service-Center-Mitglied ohne globale Rechte darf Akte mit service_center-Gate öffnen'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($proc, [$gateSc], $ctxOutsider),
            'Nicht-Mitglied des Service-Centers darf Akte nicht öffnen'
        );
    }

    private function testOrganizationalPositionGateAccess(): void
    {
        $ctxPosHolder  = $this->accessService->buildContext(6, 'requester', []);
        $ctxExpiredPos = $this->accessService->buildContext(10, 'requester', []);

        $proc = $this->makeProcurement(104, ProcurementStatus::IN_REVIEW);
        $gatePos = $this->makeGate(30, 104, 'position', '12', ProcurementGateStatus::PENDING);

        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gatePos], $ctxPosHolder),
            'Inhaber einer aktiven IRM-Stelle darf Akte mit position-Gate öffnen'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($proc, [$gatePos], $ctxExpiredPos),
            'Benutzer ohne aktive IRM-Stelle darf Akte nicht öffnen'
        );
    }

    private function testActiveDeputyInheritsUserAndPositionGateAccess(): void
    {
        $ctxActiveDeputy  = $this->accessService->buildContext(7, 'requester', []);
        $ctxExpiredDeputy = $this->accessService->buildContext(8, 'requester', []);

        $proc = $this->makeProcurement(105, ProcurementStatus::IN_REVIEW);
        $gateUser = $this->makeGate(40, 105, 'user', '2', ProcurementGateStatus::PENDING);
        $gatePos  = $this->makeGate(41, 105, 'position', '12', ProcurementGateStatus::PENDING);

        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gateUser], $ctxActiveDeputy),
            'Aktiver Stellvertreter darf Akte für Einzeluser-Gate der vertretenen Person öffnen'
        );
        $this->assert(
            $this->accessService->canViewProcurement($proc, [$gatePos], $ctxActiveDeputy),
            'Aktiver Stellvertreter darf Akte für IRM-Stellen-Gate der vertretenen Person öffnen'
        );
        $this->assert(
            !$this->accessService->canViewProcurement($proc, [$gateUser], $ctxExpiredDeputy),
            'Abgelaufener Stellvertreter darf Akte NICHT öffnen'
        );
    }

    private function testSkippedGateDoesNotGrantAccess(): void
    {
        $ctxSingle = $this->accessService->buildContext(2, 'requester', []);
        $proc = $this->makeProcurement(106, ProcurementStatus::IN_REVIEW);
        $skippedGate = $this->makeGate(50, 106, 'user', '2', ProcurementGateStatus::SKIPPED_BY_CONDITION);

        $this->assert(
            !$this->accessService->canViewProcurement($proc, [$skippedGate], $ctxSingle),
            'Per Bedingung übersprungenes Gate darf keinen Aktenzugriff gewähren'
        );
    }

    private function testBuildGateAccessSqlClauseUniqueNamedParams(): void
    {
        $ctxDeputy = $this->accessService->buildContext(7, 'requester', []);
        $clauseAll = $this->accessService->buildGateAccessSqlClause($ctxDeputy, 'g_acc', 'r', 'acc', onlyActionable: false);
        $clauseAct = $this->accessService->buildGateAccessSqlClause($ctxDeputy, 'g_pend', 'r', 'pa', onlyActionable: true);

        $this->assert(str_contains($clauseAll['sql'], "g_acc.status <> 'skipped_by_condition'"), 'All-Clause schließt skipped_by_condition aus');
        $this->assert(str_contains($clauseAct['sql'], "g_pend.status IN ('pending', 'in_progress', 'clarification_requested')"), 'Actionable-Clause filtert auf aktive Gate-Status');
        $this->assert(in_array('12', $clauseAll['params'], true), 'SQL-Parameter enthalten geerbte IRM-Stelle 12 des Vertretenen');
        $this->assert(in_array('2', $clauseAll['params'], true), 'SQL-Parameter enthalten vertretene User-ID 2');

        // Prüfen, dass jeder benannte Parameter exakt 1x im SQL vorkommt (ATTR_EMULATE_PREPARES=false)
        foreach (array_keys($clauseAll['params']) as $paramName) {
            $count = preg_match_all('/' . preg_quote($paramName, '/') . '\b/', $clauseAll['sql']);
            $this->assert($count === 1, "Parameter {$paramName} darf im SQL exakt 1x vorkommen (gefunden: {$count})");
        }
    }
}

if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $test = new AppProcurementAccessTest();
    $test->runAll();
}
