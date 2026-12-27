<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\DTOs\Scim\CreateScimTokenDto;
use App\DTOs\Scim\ScimPatchOperationDto;
use App\DTOs\Scim\ScimUserDto;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ScimException;
use App\Exceptions\ValidationException;
use App\Models\Role;
use App\Models\ScimApiToken;
use App\Models\ScimGroupMapping;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ScimMappingRepository;
use App\Repositories\ScimTokenRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\ModuleManagementService;
use App\Services\ScimProvisioningService;
use App\Controllers\Api\ScimApiController;
use App\Controllers\Admin\ScimAdminController;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

if (!class_exists('Tests\Unit\ScimMockPdo')) {
    final class ScimMockPdo extends PDO
    {
        public int $beginTransactionCount = 0;
        public int $commitCount = 0;
        public int $rollBackCount = 0;
        public bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->beginTransactionCount++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCount++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCount++;
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            $this->inTx = false;
            return false;
        }

        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            return new class extends \PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                public function fetchColumn(int $column = 0): mixed { return false; }
            };
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
        {
            return new class extends \PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                public function fetchColumn(int $column = 0): mixed { return false; }
            };
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '1';
        }
    }
}

final class ScimProvisioningTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct()
    {
        $this->utc = new DateTimeZone('UTC');
        $this->clock = new class implements ClockInterface {
            private int $ts = 1770000000;
            public function now(): DateTimeImmutable {
                return (new DateTimeImmutable('@' . $this->ts))->setTimezone(new DateTimeZone('UTC'));
            }
            public function setTimestamp(int $ts): void {
                $this->ts = $ts;
            }
        };
    }

    private function assert(bool $condition, string $message = 'Assertion failed'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion #{$this->assertions} fehlgeschlagen: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion #{$this->assertions} fehlgeschlagen: {$message} (Erwartet: {$eStr}, Erhalten: {$aStr})");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assert($condition === true, $message);
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assert($condition === false, $message);
    }

    public function runAll(): void
    {
        $this->testStrictTypesAndDtoImmutability();
        $this->testSystemModuleScimEnum();
        $this->testModuleManagementDefaultOptIn();
        $this->testScimTokenGenerationAndTimingSafeValidation();
        $this->testServiceProviderConfigAndSchemas();
        $this->testScimUserCreationValidationAndUniqueness();
        $this->testScimUserPatchOperationsAndImmediateDeactivation();
        $this->testScimUserDeleteSoftDeactivation();
        $this->testScimGroupListingAndDetail();
        $this->testModuleDisabledBehavior();
        $this->testScimApiControllerRoutingAndResponses();
        $this->testScimAdminControllerWorkflow();

        echo "  [OK] ScimProvisioningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testStrictTypesAndDtoImmutability(): void
    {
        $tokenDto = new CreateScimTokenDto(
            name:        'Azure Entra Provisioner',
            expiresAt:   $this->clock->now()->modify('+90 days'),
            actorUserId: 1
        );
        $this->assertTrue((new ReflectionClass($tokenDto))->isReadOnly(), 'CreateScimTokenDto muss readonly sein');
        $this->assertSame('Azure Entra Provisioner', $tokenDto->name);
        $this->assertSame(1, $tokenDto->actorUserId);

        $mapDto = new CreateScimGroupMappingDto(
            scimGroupName:         'SG-Admins',
            targetRoleId:          1,
            targetServiceCenterId: 2
        );
        $this->assertTrue((new ReflectionClass($mapDto))->isReadOnly(), 'CreateScimGroupMappingDto muss readonly sein');
        $this->assertSame('SG-Admins', $mapDto->scimGroupName);
        $this->assertSame(1, $mapDto->targetRoleId);
        $this->assertSame(2, $mapDto->targetServiceCenterId);

        $userDto = new ScimUserDto(
            userName:   'john.doe@company.com',
            externalId: 'ext-1234',
            email:      'john.doe@company.com',
            firstName:  'John',
            lastName:   'Doe',
            department: 'IT Infrastructure',
            phone:      '+49 123 45678',
            active:     true,
            groups:     ['SG-Admins']
        );
        $this->assertTrue((new ReflectionClass($userDto))->isReadOnly(), 'ScimUserDto muss readonly sein');
        $this->assertSame('ext-1234', $userDto->externalId);

        $patchDto = new ScimPatchOperationDto(
            op:    'replace',
            path:  'active',
            value: false
        );
        $this->assertTrue((new ReflectionClass($patchDto))->isReadOnly(), 'ScimPatchOperationDto muss readonly sein');
        $this->assertSame('replace', $patchDto->op);
        $this->assertSame(false, $patchDto->value);
    }

    private function testSystemModuleScimEnum(): void
    {
        $scim = SystemModule::SCIM;
        $this->assertSame('scim', $scim->value, 'SystemModule::SCIM value');
        $this->assertSame('module.scim.enabled', $scim->settingKey(), 'settingKey');
        $this->assertSame('MODULE_SCIM_ENABLED', $scim->envKey(), 'envKey');
        $this->assertSame('SCIM 2.0 Identity Provisioning', $scim->label(), 'label');
        $this->assertTrue(str_contains($scim->description(), 'RFC 7643'), 'description enthält RFC 7643');
        $this->assertSame('users', $scim->icon(), 'icon');
    }

    private function testModuleManagementDefaultOptIn(): void
    {
        ModuleManagementService::clearCache();

        // 1. Fallback ohne .env oder DB-Override: SCIM muss standardmäßig inaktiv sein (opt-in)
        $modService = new ModuleManagementService(new ScimMockPdo());
        $this->assertFalse($modService->isEnabled(SystemModule::SCIM), 'SCIM muss per Default deaktiviert sein (opt-in)');

        // 2. Status-DTO Prüfung
        $status = $modService->getModuleStatus(SystemModule::SCIM);
        $this->assertFalse($status->isEnabled, 'getModuleStatus isEnabled');
        $this->assertFalse($status->dbValue, 'dbValue Fallback für SCIM ist false');

        // Andere Module sind standardmäßig aktiv
        $this->assertTrue($modService->isEnabled(SystemModule::TICKETING), 'Ticketing ist standardmäßig aktiv');
    }

    private function testScimTokenGenerationAndTimingSafeValidation(): void
    {
        $mockTokens = [];
        $recordedAudits = [];

        $tokenRepo = new class($mockTokens) extends ScimTokenRepository {
            public array $tokens = [];
            public function __construct(array &$tokens) { $this->tokens = &$tokens; }
            public function create(CreateScimTokenDto $dto, string $tokenHash, string $tokenPrefix): ScimApiToken {
                $id = count($this->tokens) + 1;
                $t = new ScimApiToken(
                    id:              $id,
                    name:            $dto->name,
                    tokenHash:       $tokenHash,
                    tokenPrefix:     $tokenPrefix,
                    isActive:        true,
                    expiresAt:       $dto->expiresAt,
                    lastUsedAt:      null,
                    createdByUserId: $dto->actorUserId,
                    createdAt:       new DateTimeImmutable(),
                    updatedAt:       new DateTimeImmutable()
                );
                $this->tokens[$id] = $t;
                return $t;
            }
            public function findByTokenHash(string $hash): ?ScimApiToken {
                foreach ($this->tokens as $t) {
                    if ($t->tokenHash === $hash) { return $t; }
                }
                return null;
            }
            public function findById(int $id): ?ScimApiToken {
                return $this->tokens[$id] ?? null;
            }
            public function findAll(): array {
                return array_values($this->tokens);
            }
            public function revoke(int $id): void {
                if (isset($this->tokens[$id])) {
                    $cur = $this->tokens[$id];
                    $this->tokens[$id] = new ScimApiToken(
                        id:              $cur->id,
                        name:            $cur->name,
                        tokenHash:       $cur->tokenHash,
                        tokenPrefix:     $cur->tokenPrefix,
                        isActive:        false,
                        expiresAt:       $cur->expiresAt,
                        lastUsedAt:      $cur->lastUsedAt,
                        createdByUserId: $cur->createdByUserId,
                        createdAt:       $cur->createdAt,
                        updatedAt:       new DateTimeImmutable()
                    );
                }
            }
            public function recordUsage(int $id, DateTimeImmutable $usedAt): void {
                if (isset($this->tokens[$id])) {
                    $cur = $this->tokens[$id];
                    $this->tokens[$id] = new ScimApiToken(
                        id:              $cur->id,
                        name:            $cur->name,
                        tokenHash:       $cur->tokenHash,
                        tokenPrefix:     $cur->tokenPrefix,
                        isActive:        $cur->isActive,
                        expiresAt:       $cur->expiresAt,
                        lastUsedAt:      $usedAt,
                        createdByUserId: $cur->createdByUserId,
                        createdAt:       $cur->createdAt,
                        updatedAt:       $cur->updatedAt
                    );
                }
            }
        };

        $auditRepo = new class($recordedAudits) extends AuditLogRepository {
            public array $audits = [];
            public function __construct(array &$audits) { $this->audits = &$audits; }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:                 new ScimMockPdo(),
            scimTokenRepository: $tokenRepo,
            auditLogger:         new AuditLoggerService($auditRepo, $this->clock),
            moduleService:       $modService,
            clock:               $this->clock
        );

        // 1. Token anlegen
        $dto = new CreateScimTokenDto('Okta SCIM Client', $this->clock->now()->modify('+30 days'), 42);
        $res = $svc->createToken($dto);

        $plain = $res['plainTextToken'];
        $token = $res['token'];

        $this->assertTrue(str_starts_with($plain, 'scim_'), 'Token muss mit scim_ beginnen');
        $this->assertSame(hash('sha256', $plain), $token->tokenHash, 'Token-Hash muss SHA-256 entsprechen');
        $this->assertSame(1, count($recordedAudits), 'Audit-Log für Token-Erstellung geschrieben');
        $this->assertSame('scim_token_created', $recordedAudits[0]->action);

        // 2. Authentifizierung mit gültigem Token
        $authed = $svc->authenticateBearer("Bearer {$plain}");
        $this->assertSame($token->id, $authed->id, 'Token erfolgreich authentifiziert');
        $this->assertTrue($authed->isValid($this->clock->now()), 'Token ist gültig');

        // 3. Authentifizierung mit falschem Token schlägt fehl (401)
        $failed = false;
        try {
            $svc->authenticateBearer("Bearer scim_invalid_token_123");
        } catch (ScimException $e) {
            $failed = true;
            $this->assertSame(401, $e->getCode(), 'Fehlercode muss 401 sein');
        }
        $this->assertTrue($failed, 'Ungültiges Token muss ScimException(401) werfen');

        // 4. Token widerrufen
        $svc->revokeToken($token->id, 42);
        $revokedFailed = false;
        try {
            $svc->authenticateBearer("Bearer {$plain}");
        } catch (ScimException $e) {
            $revokedFailed = true;
            $this->assertSame(401, $e->getCode());
        }
        $this->assertTrue($revokedFailed, 'Widerrufenes Token muss abgelehnt werden');
    }

    private function testServiceProviderConfigAndSchemas(): void
    {
        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:           new ScimMockPdo(),
            moduleService: $modService,
            clock:         $this->clock
        );

        $cfg = $svc->getServiceProviderConfig('https://helpdesk.company.local');
        $this->assertSame(['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'], $cfg['schemas']);
        $this->assertTrue($cfg['patch']['supported'], 'PATCH muss unterstützt sein');
        $this->assertTrue($cfg['filter']['supported'], 'Filter muss unterstützt sein');
        $this->assertSame('oauthbearertoken', $cfg['authenticationSchemes'][0]['type']);

        $schemas = $svc->getSchemas();
        $this->assertSame(2, $schemas['totalResults'], '2 Kern-Schemas vorhanden');
        $this->assertSame('urn:ietf:params:scim:api:messages:2.0:ListResponse', $schemas['schemas'][0]);

        $userSchema = $svc->getSchema('urn:ietf:params:scim:schemas:core:2.0:User');
        $this->assertSame('User', $userSchema['name']);

        $types = $svc->getResourceTypes('https://helpdesk.company.local');
        $this->assertSame(2, $types['totalResults']);
    }

    private function testScimUserCreationValidationAndUniqueness(): void
    {
        $usersDb = [];
        $mappingsDb = [];
        $audits = [];

        $userRepo = new class($usersDb, $this->clock) extends UserRepository {
            public array $users = [];
            public function __construct(array &$users, private ClockInterface $clk) { $this->users = &$users; }
            public function findByUsername(string $username): ?User {
                foreach ($this->users as $u) {
                    if (strcasecmp($u->username, $username) === 0) { return $u; }
                }
                return null;
            }
            public function findByScimExternalId(string $externalId): ?User {
                foreach ($this->users as $u) {
                    if ($u->scimExternalId === $externalId) { return $u; }
                }
                return null;
            }
            public function findById(int $id): ?User {
                return $this->users[$id] ?? null;
            }
            public function createScimUser(
                string $username, string $email, string $firstName, string $lastName,
                ?string $department, ?string $phone, int $roleId, ?string $scimExternalId,
                bool $isActive, DateTimeImmutable $nowUtc
            ): int {
                $id = count($this->users) + 1;
                $u = new User(
                    id:                  $id,
                    roleId:              $roleId,
                    role:                UserRole::REQUESTER,
                    roleName:            'Requester',
                    username:            $username,
                    email:               $email,
                    passwordHash:        '',
                    firstName:           $firstName,
                    lastName:            $lastName,
                    department:          $department,
                    phone:               $phone,
                    isActive:            $isActive,
                    isAnonymized:        false,
                    anonymizedAt:        null,
                    failedLoginAttempts: 0,
                    lockedUntil:         null,
                    lastLoginAt:         null,
                    createdAt:           $nowUtc,
                    updatedAt:           $nowUtc,
                    authSource:          'scim',
                    mustChangePassword:  false,
                    scimExternalId:      $scimExternalId
                );
                $this->users[$id] = $u;
                return $id;
            }
        };

        $mapRepo = new class($mappingsDb) extends ScimMappingRepository {
            public array $mappings = [];
            public function __construct(array &$mappings) { $this->mappings = &$mappings; }
            public function findByGroupName(string $groupName): ?ScimGroupMapping {
                foreach ($this->mappings as $m) {
                    if (strcasecmp($m->scimGroupName, $groupName) === 0) { return $m; }
                }
                return null;
            }
        };
        $mappingsDb[] = new ScimGroupMapping(
            id:                    1,
            scimGroupName:         'Entra-Agents',
            targetRoleId:          2,
            targetServiceCenterId: 10,
            createdAt:             new DateTimeImmutable(),
            updatedAt:             new DateTimeImmutable(),
            roleName:              'Agent',
            roleSlug:              'agent'
        );

        $roleRepo = new class extends RoleRepository {
            public function __construct() {}
            public function findBySlug(string $slug): ?Role {
                return new Role(
                    id: 1, slug: 'requester', name: 'Requester',
                    description: null, isSystem: true, baseRole: UserRole::REQUESTER,
                    createdAt: new DateTimeImmutable(), permissionSlugs: []
                );
            }
            public function findById(int $id): ?Role {
                return new Role(
                    id: $id, slug: 'agent', name: 'Agent',
                    description: null, isSystem: true, baseRole: UserRole::AGENT,
                    createdAt: new DateTimeImmutable(), permissionSlugs: []
                );
            }
        };

        $auditRepo = new class($audits) extends AuditLogRepository {
            public array $audits = [];
            public function __construct(array &$audits) { $this->audits = &$audits; }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:                   new ScimMockPdo(),
            scimMappingRepository: $mapRepo,
            userRepository:        $userRepo,
            roleRepository:        $roleRepo,
            auditLogger:           new AuditLoggerService($auditRepo, $this->clock),
            moduleService:         $modService,
            clock:                 $this->clock
        );

        // 1. Benutzer erstellen mit Gruppen-Mapping
        $payload = [
            'schemas'    => ['urn:ietf:params:scim:schemas:core:2.0:User'],
            'userName'   => 'max.mustermann@example.com',
            'externalId' => 'entra-guid-001',
            'name'       => [
                'givenName'  => 'Max',
                'familyName' => 'Mustermann',
            ],
            'emails'     => [
                ['value' => 'max.mustermann@example.com', 'type' => 'work', 'primary' => true],
            ],
            'department' => 'IT Helpdesk',
            'active'     => true,
            'groups'     => ['Entra-Agents'],
        ];

        $created = $svc->createUser($payload, 'https://helpdesk.company.local', 1);
        $this->assertSame('max.mustermann@example.com', $created['userName']);
        $this->assertSame('entra-guid-001', $created['externalId']);
        $this->assertSame('Max Mustermann', $created['displayName']);
        $this->assertSame('IT Helpdesk', $created['department']);
        $this->assertTrue($created['active']);
        $this->assertSame('scim_user_created', $audits[0]->action);

        // 2. Uniqueness Konflikt prüfen (externalId)
        $conflictExt = false;
        try {
            $svc->createUser([
                'userName'   => 'other@example.com',
                'externalId' => 'entra-guid-001', // Bereits vergeben
            ], 'https://helpdesk.company.local', 1);
        } catch (ScimException $e) {
            $conflictExt = true;
            $this->assertSame(409, $e->getCode());
            $this->assertSame('uniqueness', $e->getScimType());
        }
        $this->assertTrue($conflictExt, 'Doppelte externalId muss 409 Conflict liefern');

        // 3. Uniqueness Konflikt prüfen (userName)
        $conflictName = false;
        try {
            $svc->createUser([
                'userName'   => 'max.mustermann@example.com', // Bereits vergeben
                'externalId' => 'entra-guid-999',
            ], 'https://helpdesk.company.local', 1);
        } catch (ScimException $e) {
            $conflictName = true;
            $this->assertSame(409, $e->getCode());
            $this->assertSame('uniqueness', $e->getScimType());
        }
        $this->assertTrue($conflictName, 'Doppelter userName muss 409 Conflict liefern');
    }

    private function testScimUserPatchOperationsAndImmediateDeactivation(): void
    {
        $usersDb = [];
        $audits = [];
        $now = $this->clock->now();

        $user = new User(
            id:                  5,
            roleId:              2,
            role:                UserRole::AGENT,
            roleName:            'Agent',
            username:            'clara.clever@example.com',
            email:               'clara.clever@example.com',
            passwordHash:        '',
            firstName:           'Clara',
            lastName:            'Clever',
            department:          'Service Desk',
            phone:               '+49 111 222',
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            authSource:          'scim',
            scimExternalId:      'entra-guid-clara'
        );
        $usersDb[5] = $user;

        $userRepo = new class($usersDb, $now) extends UserRepository {
            public array $users = [];
            public int $reassignedTickets = 0;
            public function __construct(array &$users, private DateTimeImmutable $nowUtc) { $this->users = &$users; }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function countActiveAdmins(): int { return 3; }
            public function reassignOpenTickets(int $fromUserId, ?int $toUserId): int {
                $this->reassignedTickets++;
                return 2;
            }
            public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void {
                if (isset($this->users[$userId])) {
                    $cur = $this->users[$userId];
                    $this->users[$userId] = new User(
                        id:                  $cur->id,
                        roleId:              $cur->roleId,
                        role:                $cur->role,
                        roleName:            $cur->roleName,
                        username:            $cur->username,
                        email:               $cur->email,
                        passwordHash:        $cur->passwordHash,
                        firstName:           $cur->firstName,
                        lastName:            $cur->lastName,
                        department:          $cur->department,
                        phone:               $cur->phone,
                        isActive:            false,
                        isAnonymized:        $cur->isAnonymized,
                        anonymizedAt:        $cur->anonymizedAt,
                        failedLoginAttempts: $cur->failedLoginAttempts,
                        lockedUntil:         $cur->lockedUntil,
                        lastLoginAt:         $cur->lastLoginAt,
                        createdAt:           $cur->createdAt,
                        updatedAt:           $nowUtc,
                        authSource:          $cur->authSource,
                        deactivatedAt:       $nowUtc,
                        scimExternalId:      $cur->scimExternalId
                    );
                }
            }
            public function setUserActiveStatus(int $userId, bool $isActive, ?int $actorUserId, DateTimeImmutable $nowUtc): void {
                if (isset($this->users[$userId])) {
                    $cur = $this->users[$userId];
                    $this->users[$userId] = new User(
                        id:                  $cur->id,
                        roleId:              $cur->roleId,
                        role:                $cur->role,
                        roleName:            $cur->roleName,
                        username:            $cur->username,
                        email:               $cur->email,
                        passwordHash:        $cur->passwordHash,
                        firstName:           $cur->firstName,
                        lastName:            $cur->lastName,
                        department:          $cur->department,
                        phone:               $cur->phone,
                        isActive:            $isActive,
                        isAnonymized:        $cur->isAnonymized,
                        anonymizedAt:        $cur->anonymizedAt,
                        failedLoginAttempts: $cur->failedLoginAttempts,
                        lockedUntil:         $cur->lockedUntil,
                        lastLoginAt:         $cur->lastLoginAt,
                        createdAt:           $cur->createdAt,
                        updatedAt:           $nowUtc,
                        authSource:          $cur->authSource,
                        deactivatedAt:       $isActive ? null : $nowUtc,
                        scimExternalId:      $cur->scimExternalId
                    );
                }
            }
            public function updateScimUserData(
                int $userId, string $email, string $firstName, string $lastName,
                ?string $department, ?string $phone, ?int $roleId, ?string $scimExternalId,
                DateTimeImmutable $nowUtc
            ): void {
                if (isset($this->users[$userId])) {
                    $cur = $this->users[$userId];
                    $this->users[$userId] = new User(
                        id:                  $cur->id,
                        roleId:              $roleId ?? $cur->roleId,
                        role:                $cur->role,
                        roleName:            $cur->roleName,
                        username:            $cur->username,
                        email:               $email,
                        passwordHash:        $cur->passwordHash,
                        firstName:           $firstName,
                        lastName:            $lastName,
                        department:          $department,
                        phone:               $phone,
                        isActive:            $cur->isActive,
                        isAnonymized:        $cur->isAnonymized,
                        anonymizedAt:        $cur->anonymizedAt,
                        failedLoginAttempts: $cur->failedLoginAttempts,
                        lockedUntil:         $cur->lockedUntil,
                        lastLoginAt:         $cur->lastLoginAt,
                        createdAt:           $cur->createdAt,
                        updatedAt:           $nowUtc,
                        authSource:          $cur->authSource,
                        scimExternalId:      $scimExternalId ?? $cur->scimExternalId
                    );
                }
            }
        };

        $auditRepo = new class($audits) extends AuditLogRepository {
            public array $audits = [];
            public function __construct(array &$audits) { $this->audits = &$audits; }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:            new ScimMockPdo(),
            userRepository: $userRepo,
            auditLogger:    new AuditLoggerService($auditRepo, $this->clock),
            moduleService:  $modService,
            clock:          $this->clock
        );

        // 1. PATCH mit path: active, value: false (Sofort-Deprovisionierung)
        $patchPayload = [
            'schemas'    => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
            'Operations' => [
                [
                    'op'    => 'replace',
                    'path'  => 'active',
                    'value' => false,
                ],
            ],
        ];

        $res = $svc->patchUser(5, $patchPayload, 'https://helpdesk.company.local', 1);
        $this->assertFalse($res['active'], 'Benutzerkonto muss nach PATCH sofort inaktiv sein');
        $this->assertSame(1, $userRepo->reassignedTickets, 'Offene Tickets müssen bei Deaktivierung freigegeben werden');
        $this->assertSame('scim_user_disabled', $audits[0]->action, 'Audit-Trail muss scim_user_disabled enthalten');

        // 2. PATCH mit Entra ID Style: value => ['active' => true]
        $reactivatePayload = [
            'schemas'    => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
            'Operations' => [
                [
                    'op'    => 'Replace',
                    'value' => [
                        'active' => true,
                    ],
                ],
            ],
        ];

        $res2 = $svc->patchUser(5, $reactivatePayload, 'https://helpdesk.company.local', 1);
        $this->assertTrue($res2['active'], 'Benutzerkonto muss nach Reaktivierung aktiv sein');
        $this->assertSame('scim_user_enabled', $audits[1]->action, 'Audit-Trail scim_user_enabled');

        // 3. PATCH für Namens- und Abteilungsänderung
        $attrPayload = [
            'schemas'    => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
            'Operations' => [
                [
                    'op'    => 'replace',
                    'path'  => 'department',
                    'value' => 'Enterprise Architecture',
                ],
            ],
        ];
        $res3 = $svc->patchUser(5, $attrPayload, 'https://helpdesk.company.local', 1);
        $this->assertSame('Enterprise Architecture', $res3['department']);
        $this->assertSame('scim_user_updated', $audits[2]->action);
    }

    private function testScimUserDeleteSoftDeactivation(): void
    {
        $usersDb = [];
        $audits = [];
        $now = $this->clock->now();

        $user = new User(
            id:                  9,
            roleId:              1,
            role:                UserRole::REQUESTER,
            roleName:            'Requester',
            username:            'markus.meier@example.com',
            email:               'markus.meier@example.com',
            passwordHash:        '',
            firstName:           'Markus',
            lastName:            'Meier',
            department:          'Sales',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            authSource:          'scim'
        );
        $usersDb[9] = $user;

        $userRepo = new class($usersDb, $now) extends UserRepository {
            public array $users = [];
            public function __construct(array &$users, private DateTimeImmutable $nowUtc) { $this->users = &$users; }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function countActiveAdmins(): int { return 2; }
            public function reassignOpenTickets(int $fromUserId, ?int $toUserId): int { return 0; }
            public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void {
                if (isset($this->users[$userId])) {
                    $cur = $this->users[$userId];
                    $this->users[$userId] = new User(
                        id:                  $cur->id,
                        roleId:              $cur->roleId,
                        role:                $cur->role,
                        roleName:            $cur->roleName,
                        username:            $cur->username,
                        email:               $cur->email,
                        passwordHash:        $cur->passwordHash,
                        firstName:           $cur->firstName,
                        lastName:            $cur->lastName,
                        department:          $cur->department,
                        phone:               $cur->phone,
                        isActive:            false,
                        isAnonymized:        $cur->isAnonymized,
                        anonymizedAt:        $cur->anonymizedAt,
                        failedLoginAttempts: $cur->failedLoginAttempts,
                        lockedUntil:         $cur->lockedUntil,
                        lastLoginAt:         $cur->lastLoginAt,
                        createdAt:           $cur->createdAt,
                        updatedAt:           $nowUtc,
                        authSource:          $cur->authSource,
                        deactivatedAt:       $nowUtc
                    );
                }
            }
        };

        $auditRepo = new class($audits) extends AuditLogRepository {
            public array $audits = [];
            public function __construct(array &$audits) { $this->audits = &$audits; }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:            new ScimMockPdo(),
            userRepository: $userRepo,
            auditLogger:    new AuditLoggerService($auditRepo, $this->clock),
            moduleService:  $modService,
            clock:          $this->clock
        );

        $svc->deleteUser(9, 1);
        $this->assertFalse($userRepo->findById(9)->isActive, 'Benutzer muss nach DELETE soft-deaktiviert sein');
        $this->assertSame('scim_user_disabled', $audits[0]->action);
    }

    private function testScimGroupListingAndDetail(): void
    {
        $roleRepo = new class extends RoleRepository {
            public function __construct() {}
            public function findAll(): array {
                return [
                    new Role(1, 'requester', 'Requester', null, true, UserRole::REQUESTER, new DateTimeImmutable(), []),
                    new Role(2, 'agent', 'Service Desk Agent', null, true, UserRole::AGENT, new DateTimeImmutable(), []),
                ];
            }
            public function findById(int $id): ?Role {
                return $id === 2
                    ? new Role(2, 'agent', 'Service Desk Agent', null, true, UserRole::AGENT, new DateTimeImmutable(), [])
                    : null;
            }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:            new ScimMockPdo(),
            roleRepository: $roleRepo,
            moduleService:  $modService,
            clock:          $this->clock
        );

        $list = $svc->listGroups(null, 1, 10, 'https://helpdesk.company.local');
        $this->assertSame(2, $list['totalResults']);
        $this->assertSame('Service Desk Agent', $list['Resources'][1]['displayName']);

        $grp = $svc->getGroup(2, 'https://helpdesk.company.local');
        $this->assertSame('Service Desk Agent', $grp['displayName']);
        $this->assertSame('2', $grp['id']);
    }

    private function testModuleDisabledBehavior(): void
    {
        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return false; } // Deaktiviert
        };

        $svc = new ScimProvisioningService(
            pdo:           new ScimMockPdo(),
            moduleService: $modService,
            clock:         $this->clock
        );

        $blocked = false;
        try {
            $svc->checkModuleEnabled();
        } catch (ScimException $e) {
            $blocked = true;
            $this->assertSame(503, $e->getCode(), 'Bei deaktiviertem Modul muss HTTP 503 geworfen werden');
            $this->assertSame('module_disabled', $e->getScimType(), 'scimType muss module_disabled sein');
            $err = $e->toScimError();
            $this->assertSame(['urn:ietf:params:scim:api:messages:2.0:Error'], $err['schemas']);
            $this->assertSame('503', $err['status']);
        }
        $this->assertTrue($blocked, 'checkModuleEnabled() muss bei inaktivem Modul blockieren');
    }

    private function testScimApiControllerRoutingAndResponses(): void
    {
        $lastScimResponse = null;
        Response::$scimHandler = function (array $data, int $statusCode, array $headers) use (&$lastScimResponse): never {
            $lastScimResponse = [
                'data'       => $data,
                'statusCode' => $statusCode,
                'headers'    => $headers,
            ];
            throw new \RuntimeException('SCIM_RESPONSE_EMITTED');
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:           new ScimMockPdo(),
            moduleService: $modService,
            clock:         $this->clock
        );

        $ctrl = new ScimApiController($svc);

        // 1. ServiceProviderConfig abrufen
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'helpdesk.company.local';
        $req = new Request();

        try {
            $ctrl->serviceProviderConfig($req);
        } catch (\RuntimeException $e) {
            $this->assertSame('SCIM_RESPONSE_EMITTED', $e->getMessage());
        }

        $this->assertSame(200, $lastScimResponse['statusCode']);
        $this->assertSame(['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'], $lastScimResponse['data']['schemas']);

        // 2. Unberechtigter Zugriff liefert 401
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $unauthReq = new Request();
        try {
            $ctrl->listUsers($unauthReq);
        } catch (\RuntimeException $e) {
            $this->assertSame('SCIM_RESPONSE_EMITTED', $e->getMessage());
        }
        $this->assertSame(401, $lastScimResponse['statusCode'], 'Fehlender Auth-Header muss 401 liefern');

        Response::$scimHandler = null;
    }

    private function testScimAdminControllerWorkflow(): void
    {
        $tokens = [];
        $mappings = [];

        $tokenRepo = new class($tokens) extends ScimTokenRepository {
            public array $tokens = [];
            public function __construct(array &$tokens) { $this->tokens = &$tokens; }
            public function create(CreateScimTokenDto $dto, string $tokenHash, string $tokenPrefix): ScimApiToken {
                $id = count($this->tokens) + 1;
                $t = new ScimApiToken($id, $dto->name, $tokenHash, $tokenPrefix, true, $dto->expiresAt, null, $dto->actorUserId, new DateTimeImmutable(), new DateTimeImmutable());
                $this->tokens[$id] = $t;
                return $t;
            }
            public function findAll(): array { return array_values($this->tokens); }
            public function findById(int $id): ?ScimApiToken { return $this->tokens[$id] ?? null; }
            public function revoke(int $id): void {}
        };

        $mapRepo = new class($mappings) extends ScimMappingRepository {
            public array $mappings = [];
            public function __construct(array &$mappings) { $this->mappings = &$mappings; }
            public function create(CreateScimGroupMappingDto $dto): ScimGroupMapping {
                $id = count($this->mappings) + 1;
                $m = new ScimGroupMapping($id, $dto->scimGroupName, $dto->targetRoleId, $dto->targetServiceCenterId, new DateTimeImmutable(), new DateTimeImmutable());
                $this->mappings[$id] = $m;
                return $m;
            }
            public function findByGroupName(string $groupName): ?ScimGroupMapping { return null; }
            public function findById(int $id): ?ScimGroupMapping { return $this->mappings[$id] ?? null; }
            public function delete(int $id): void { unset($this->mappings[$id]); }
            public function findAll(): array { return array_values($this->mappings); }
        };

        $roleRepo = new class extends RoleRepository {
            public function __construct() {}
            public function findAll(): array { return []; }
            public function findById(int $id): ?Role {
                return new Role($id, 'agent', 'Agent', null, true, UserRole::AGENT, new DateTimeImmutable(), []);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };

        $scRepo = new class extends ServiceCenterRepository {
            public function __construct() {}
            public function findAllActive(): array { return []; }
        };

        $auditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        };

        $modService = new class extends ModuleManagementService {
            public function __construct() { parent::__construct(new ScimMockPdo()); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $svc = new ScimProvisioningService(
            pdo:                   new ScimMockPdo(),
            scimTokenRepository:   $tokenRepo,
            scimMappingRepository: $mapRepo,
            roleRepository:        $roleRepo,
            auditLogger:           new AuditLoggerService($auditRepo, $this->clock),
            moduleService:         $modService,
            clock:                 $this->clock
        );

        $adminCtrl = new ScimAdminController($svc, $roleRepo, $scRepo, $modService);

        $redirectUrl = null;
        Response::$redirectHandler = function (string $url, int $status = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new \RuntimeException('REDIRECT_CALLED');
        };

        // Token anlegen
        $_POST['name'] = 'Entra Sync 2026';
        $_POST['expires_days'] = '90';
        Session::set('user_id', 1);

        try {
            $adminCtrl->createToken(new Request());
        } catch (\RuntimeException $e) {
            $this->assertSame('REDIRECT_CALLED', $e->getMessage());
        }
        $this->assertSame('/admin/scim', $redirectUrl);
        $flashToken = Session::getFlash('new_scim_token');
        $this->assertTrue($flashToken !== null && str_starts_with($flashToken, 'scim_'), 'Klartext-Token muss in Session geflasht werden');

        // Mapping anlegen
        $_POST['scim_group_name'] = 'IT-Helpdesk-Group';
        $_POST['target_role_id']  = '2';
        $_POST['target_service_center_id'] = '5';
        try {
            $adminCtrl->saveMapping(new Request());
        } catch (\RuntimeException $e) {
            $this->assertSame('REDIRECT_CALLED', $e->getMessage());
        }
        $this->assertSame('/admin/scim', $redirectUrl);
        $this->assertSame(1, count($svc->getAllGroupMappings()), '1 Mapping vorhanden');

        Response::$redirectHandler = null;
    }
}
