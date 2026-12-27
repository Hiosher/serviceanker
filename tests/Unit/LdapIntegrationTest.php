<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\DTOs\LdapSyncResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveLdapConfigDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\DTOs\TestLdapBindDto;
use App\DTOs\TestLdapConnectionDto;
use App\Enums\AuthSource;
use App\Enums\LdapEncryption;
use App\Enums\LdapSyncStatus;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\LdapConfig;
use App\Models\LdapGroupMapping;
use App\Models\LdapUserRecord;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\Contracts\LdapClientInterface;
use App\Services\LdapAuthService;
use App\Services\LdapClientService;
use App\Services\LdapSyncService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

final class LdapIntegrationTest
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->pdo = new MockPdo();
    }

    public function runAll(): void
    {
        $this->testStrictTypingAndDtoImmutability();
        $this->testEnums();
        $this->testCryptoEncryptionAndDecryption();
        $this->testActiveDirectoryBinaryGuidConversion();
        $this->testLdapConfigModelMethods();
        $this->testLdapClientMockHandler();
        $this->testLdapAuthServiceDualStackLogin();
        $this->testLdapAuthServiceJitProvisioning();
        $this->testLdapAuthServiceExistingLdapUserSyncOnLogin();
        $this->testLdapSyncServiceFullRun();
        $this->testGroupMappingPriorityResolution();

        echo "[OK] LdapIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testStrictTypingAndDtoImmutability(): void
    {
        $classes = [
            SaveLdapConfigDto::class,
            TestLdapConnectionDto::class,
            TestLdapBindDto::class,
            SaveLdapGroupMappingDto::class,
            LdapSyncResultDto::class,
            LdapConfig::class,
            LdapGroupMapping::class,
            LdapUserRecord::class,
        ];

        foreach ($classes as $className) {
            $ref = new ReflectionClass($className);
            $this->assertTrue($ref->isReadOnly(), "{$className} muss readonly deklariert sein.");
        }

        $serviceRef = new ReflectionClass(\App\Services\LdapSyncService::class);
        $saveConfigParam = $serviceRef->getMethod('saveConfig')->getParameters()[0];
        $this->assertSame(SaveLdapConfigDto::class, $saveConfigParam->getType()?->getName(), 'saveConfig Param 0 must be App\DTOs\SaveLdapConfigDto');

        $saveMappingParam = $serviceRef->getMethod('saveMapping')->getParameters()[0];
        $this->assertSame(SaveLdapGroupMappingDto::class, $saveMappingParam->getType()?->getName(), 'saveMapping Param 0 must be App\DTOs\SaveLdapGroupMappingDto');

        $req = new \App\Core\Request();
        $this->assertFalse($req->has('is_enabled'), 'Request::has for missing key');
        $_POST['is_enabled'] = '1';
        $this->assertTrue($req->has('is_enabled'), 'Request::has for POST key');
        unset($_POST['is_enabled']);
    }

    private function testEnums(): void
    {
        $this->assertSame('none', LdapEncryption::NONE->value, 'LdapEncryption NONE');
        $this->assertSame('starttls', LdapEncryption::STARTTLS->value, 'LdapEncryption STARTTLS');
        $this->assertSame('ldaps', LdapEncryption::LDAPS->value, 'LdapEncryption LDAPS');
        $this->assertSame(389, LdapEncryption::NONE->defaultPort(), 'Port 389 für none');
        $this->assertSame(389, LdapEncryption::STARTTLS->defaultPort(), 'Port 389 für starttls');
        $this->assertSame(636, LdapEncryption::LDAPS->defaultPort(), 'Port 636 für ldaps');
        $this->assertFalse(LdapEncryption::NONE->isSecure(), 'NONE ist ungesichert');
        $this->assertTrue(LdapEncryption::LDAPS->isSecure(), 'LDAPS ist gesichert');

        $this->assertSame('local', AuthSource::LOCAL->value, 'AuthSource LOCAL');
        $this->assertSame('ldap', AuthSource::LDAP->value, 'AuthSource LDAP');
        $this->assertFalse(AuthSource::LOCAL->isExternal(), 'LOCAL ist intern');
        $this->assertTrue(AuthSource::LDAP->isExternal(), 'LDAP ist extern');

        $this->assertSame('success', LdapSyncStatus::SUCCESS->value, 'LdapSyncStatus SUCCESS');
        $this->assertSame('warning', LdapSyncStatus::WARNING->value, 'LdapSyncStatus WARNING');
        $this->assertSame('failed', LdapSyncStatus::FAILED->value, 'LdapSyncStatus FAILED');
        $this->assertSame('badge-success', LdapSyncStatus::SUCCESS->badgeClass(), 'Badge success');
    }

    private function testCryptoEncryptionAndDecryption(): void
    {
        $secret = 'SecretPassword123!@#';
        $encrypted = Crypto::encrypt($secret);

        $this->assertTrue($encrypted !== null && $encrypted !== '', 'Verschlüsselter Text darf nicht leer sein');
        $this->assertTrue($encrypted !== $secret, 'Verschlüsselter Text darf nicht dem Klartext entsprechen');

        $decrypted = Crypto::decrypt($encrypted);
        $this->assertSame($secret, $decrypted, 'Entschlüsselter Text muss dem Original entsprechen');

        // Tampering test
        $tamperedChar = ($encrypted[10] === 'X' ? 'Y' : 'X');
        $tampered = substr_replace($encrypted, $tamperedChar, 10, 1);
        $tamperedDecrypted = Crypto::decrypt($tampered);
        $this->assertNull($tamperedDecrypted, 'Manipulierter Payload muss null zurückgeben');

        $this->assertNull(Crypto::encrypt(null), 'Encrypt null gibt null');
        $this->assertNull(Crypto::decrypt(null), 'Decrypt null gibt null');
    }

    private function testActiveDirectoryBinaryGuidConversion(): void
    {
        // 16-byte binary sample
        $binaryGuid = hex2bin('968393e157774e4bb2e20b606fa277da');
        $uuidString = LdapClientService::binaryGuidToString($binaryGuid);

        // Little endian for first 3 components:
        // Byte 0-3: e1 93 83 96 -> e1938396
        // Byte 4-5: 77 57 -> 7757
        // Byte 6-7: 4b 4e -> 4b4e
        // Byte 8-9: b2 e2 -> b2e2
        // Byte 10-15: 0b606fa277da
        $expected = 'e1938396-7757-4b4e-b2e2-0b606fa277da';
        $this->assertSame($expected, $uuidString, 'AD GUID Little-Endian Konvertierung muss stimmen');
    }

    private function testLdapConfigModelMethods(): void
    {
        $now = $this->clock->now();
        $config = new LdapConfig(
            id: 1,
            isEnabled: true,
            serverName: 'Corp DC',
            host: 'dc.corp.local',
            port: 636,
            encryption: LdapEncryption::LDAPS,
            verifyCert: true,
            caCertPath: null,
            bindDn: 'CN=svc,DC=corp,DC=local',
            bindPasswordEncrypted: Crypto::encrypt('secret'),
            baseDn: 'OU=Users,DC=corp,DC=local',
            userSearchFilter: '(&(objectClass=user)(sAMAccountName={username}))',
            userSyncFilter: '(&(objectClass=user)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))',
            groupBaseDn: 'OU=Groups,DC=corp,DC=local',
            groupSearchFilter: '(&(objectClass=group)(cn=*))',
            groupMemberAttribute: 'member',
            attributeMapping: ['username' => 'sAMAccountName', 'email' => 'mail'],
            defaultRoleId: 2,
            jitProvisioning: true,
            syncOnLogin: true,
            deactivateMissingUsers: true,
            lastSyncAt: null,
            lastSyncStatus: null,
            lastSyncMessage: null,
            createdAt: $now,
            updatedAt: $now
        );

        $this->assertSame('sAMAccountName', $config->attribute('username'), 'attribute mapping username');
        $this->assertSame('mail', $config->attribute('email'), 'attribute mapping email');
        $this->assertSame('fallback', $config->attribute('missing', 'fallback'), 'attribute mapping fallback');
        $this->assertTrue($config->hasBindCredentials(), 'hasBindCredentials true');
        $this->assertTrue($config->isSecure(), 'isSecure true');
    }

    private function testLdapClientMockHandler(): void
    {
        $client = new LdapClientService();

        LdapClientService::setMockHandler(function (string $method, array $args) {
            if ($method === 'testConnection') {
                return ['success' => true, 'message' => 'Mock connected'];
            }
            if ($method === 'testBind') {
                return ['success' => true, 'message' => 'Mock bound'];
            }
            return null;
        });

        $connRes = $client->testConnection(new TestLdapConnectionDto(
            host: '127.0.0.1',
            port: 636,
            encryption: LdapEncryption::LDAPS
        ));
        $this->assertTrue($connRes['success'], 'Mock testConnection success');
        $this->assertSame('Mock connected', $connRes['message'], 'Mock testConnection message');

        $bindRes = $client->testBind(new TestLdapBindDto(
            host: '127.0.0.1',
            port: 636,
            encryption: LdapEncryption::LDAPS,
            verifyCert: true,
            caCertPath: null,
            bindDn: 'CN=admin',
            bindPassword: 'pass'
        ));
        $this->assertTrue($bindRes['success'], 'Mock testBind success');

        LdapClientService::setMockHandler(null);
    }

    private function testLdapAuthServiceDualStackLogin(): void
    {
        $now = $this->clock->now();
        $recordedAuditLogs = [];

        $auditLogRepo = $this->createMockAuditLogRepo($recordedAuditLogs);
        $auditLogger = new AuditLoggerService($auditLogRepo, $this->clock);

        $configRepo = new class($this->pdo) extends LdapConfigRepository {
            public function findConfig(): ?LdapConfig {
                return null; // LDAP ist offline / nicht konfiguriert
            }
        };

        $groupMappingRepo = new class($this->pdo) extends LdapGroupMappingRepository {
            public function findAllByConfigId(int $configId): array { return []; }
        };

        $localAdmin = new User(
            id: 1,
            roleId: 1,
            role: UserRole::ADMIN,
            roleName: 'Systemadministrator',
            username: 'local.admin',
            email: 'admin@local.test',
            passwordHash: password_hash('EmergencyPass123!', PASSWORD_BCRYPT),
            firstName: 'Notfall',
            lastName: 'Admin',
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
            authSource: 'local'
        );

        $userRepo = new class($this->pdo, $localAdmin) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findByIdentifier(string $identifier): ?User {
                return ($identifier === $this->user->username || $identifier === $this->user->email) ? $this->user : null;
            }
            public function findById(int $id): ?User {
                return $id === $this->user->id ? $this->user : null;
            }
            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $loginAtUtc): void {}
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.view.all', 'ldap.manage'];
            }
        };

        $ldapClient = new LdapClientService();
        $ldapAuthService = new LdapAuthService(
            $this->pdo,
            $configRepo,
            $groupMappingRepo,
            $userRepo,
            $auditLogger,
            $ldapClient,
            $this->clock,
            $this->createMockRoleRepository()
        );

        $authService = new \App\Services\AuthService(
            $this->pdo,
            $userRepo,
            $auditLogger,
            $this->clock,
            $ldapAuthService
        );

        // Notfall-Admin kann sich lokal anmelden
        $result = $authService->authenticate(new \App\DTOs\LoginRequestDto(
            identifier: 'local.admin',
            password: 'EmergencyPass123!'
        ));

        $this->assertSame('local.admin', $result['user']->username, 'Lokaler Admin muss sich anmelden können');
        $this->assertSame('local', $result['user']->authSource, 'Auth source ist local');
    }

    private function testLdapAuthServiceJitProvisioning(): void
    {
        $now = $this->clock->now();
        $recordedAuditLogs = [];
        $auditLogRepo = $this->createMockAuditLogRepo($recordedAuditLogs);
        $auditLogger = new AuditLoggerService($auditLogRepo, $this->clock);

        $mockConfig = new LdapConfig(
            id: 1,
            isEnabled: true,
            serverName: 'Domain Controller',
            host: 'dc.test.lan',
            port: 636,
            encryption: LdapEncryption::LDAPS,
            verifyCert: true,
            caCertPath: null,
            bindDn: 'CN=svc',
            bindPasswordEncrypted: Crypto::encrypt('secret'),
            baseDn: 'OU=Users',
            userSearchFilter: '(&(objectClass=user)(sAMAccountName={username}))',
            userSyncFilter: '(&(objectClass=user))',
            groupBaseDn: 'OU=Groups',
            groupSearchFilter: '(&(objectClass=group))',
            groupMemberAttribute: 'member',
            attributeMapping: [],
            defaultRoleId: 2, // Requester
            jitProvisioning: true,
            syncOnLogin: true,
            deactivateMissingUsers: true,
            lastSyncAt: null,
            lastSyncStatus: null,
            lastSyncMessage: null,
            createdAt: $now,
            updatedAt: $now
        );

        $configRepo = new class($this->pdo, $mockConfig) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private LdapConfig $config) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig { return $this->config; }
        };

        $mockMapping = new LdapGroupMapping(
            id: 1,
            ldapConfigId: 1,
            groupDn: 'CN=SG_Helpdesk,OU=Groups,DC=test,DC=lan',
            groupName: 'SG_Helpdesk',
            targetRoleId: 3, // Agent
            targetServiceCenterId: null,
            priority: 20,
            createdAt: $now,
            updatedAt: $now
        );

        $groupMappingRepo = new class($this->pdo, [$mockMapping]) extends LdapGroupMappingRepository {
            public function __construct(PDO $pdo, private array $mappings) { parent::__construct($pdo); }
            public function findAllByConfigId(int $configId): array { return $this->mappings; }
        };

        $createdUsers = [];
        $userRepo = new class($this->pdo, $createdUsers) extends UserRepository {
            public function __construct(PDO $pdo, public array &$created) { parent::__construct($pdo); }
            public function findByLdapGuid(string $guid): ?User { return null; }
            public function findByUsername(string $username): ?User { return null; }
            public function findByEmail(string $email): ?User { return null; }
            public function findByIdentifier(string $identifier): ?User { return null; }
            public function createLdapUser(
                string $username,
                string $email,
                string $firstName,
                string $lastName,
                ?string $department,
                ?string $phone,
                int $roleId,
                string $ldapGuid,
                string $ldapDn,
                DateTimeImmutable $nowUtc
            ): int {
                $newId = count($this->created) + 100;
                $this->created[$newId] = new User(
                    id: $newId,
                    roleId: $roleId,
                    role: UserRole::AGENT,
                    roleName: 'ITIL Agent',
                    username: $username,
                    email: $email,
                    passwordHash: 'dummy',
                    firstName: $firstName,
                    lastName: $lastName,
                    department: $department,
                    phone: $phone,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                    authSource: 'ldap',
                    ldapGuid: $ldapGuid,
                    ldapDn: $ldapDn
                );
                return $newId;
            }
            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $loginAtUtc): void {}
            public function findById(int $id): ?User { return $this->created[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work']; }
        };

        $client = new LdapClientService();
        LdapClientService::setMockHandler(function (string $method, array $args) {
            if ($method === 'authenticate') {
                return true;
            }
            if ($method === 'findUserByUsername') {
                return new LdapUserRecord(
                    guid: '11111111-2222-3333-4444-555555555555',
                    dn: 'CN=Anna Schmidt,OU=Users,DC=test,DC=lan',
                    username: 'anna.schmidt',
                    email: 'anna.schmidt@test.lan',
                    firstName: 'Anna',
                    lastName: 'Schmidt',
                    department: 'Support',
                    phone: '+49 123 45678',
                    groups: ['CN=SG_Helpdesk,OU=Groups,DC=test,DC=lan'],
                    isActive: true
                );
            }
            return null;
        });

        $ldapAuthService = new LdapAuthService(
            $this->pdo,
            $configRepo,
            $groupMappingRepo,
            $userRepo,
            $auditLogger,
            $client,
            $this->clock,
            $this->createMockRoleRepository()
        );

        $authResult = $ldapAuthService->attemptLdapLogin('anna.schmidt', 'ValidPassword123!', '127.0.0.1', 'CLI-Test');

        $this->assertTrue($authResult !== null, 'JIT Login muss erfolgreich sein');
        $this->assertSame('anna.schmidt', $authResult['user']->username, 'Username muss anna.schmidt sein');
        $this->assertSame(3, $authResult['user']->roleId, 'Rolle muss über SG_Helpdesk gemappt sein (Agent = 3)');
        $this->assertSame('ldap', $authResult['user']->authSource, 'AuthSource muss ldap sein');

        LdapClientService::setMockHandler(null);
    }

    private function testLdapAuthServiceExistingLdapUserSyncOnLogin(): void
    {
        $now = $this->clock->now();
        $recordedAuditLogs = [];
        $auditLogRepo = $this->createMockAuditLogRepo($recordedAuditLogs);
        $auditLogger = new AuditLoggerService($auditLogRepo, $this->clock);

        $mockConfig = new LdapConfig(
            id: 1,
            isEnabled: true,
            serverName: 'Domain Controller',
            host: 'dc.test.lan',
            port: 636,
            encryption: LdapEncryption::LDAPS,
            verifyCert: true,
            caCertPath: null,
            bindDn: 'CN=svc',
            bindPasswordEncrypted: Crypto::encrypt('secret'),
            baseDn: 'OU=Users',
            userSearchFilter: '(&(objectClass=user)(sAMAccountName={username}))',
            userSyncFilter: '(&(objectClass=user))',
            groupBaseDn: 'OU=Groups',
            groupSearchFilter: '(&(objectClass=group))',
            groupMemberAttribute: 'member',
            attributeMapping: [],
            defaultRoleId: 2,
            jitProvisioning: true,
            syncOnLogin: true,
            deactivateMissingUsers: true,
            lastSyncAt: null,
            lastSyncStatus: null,
            lastSyncMessage: null,
            createdAt: $now,
            updatedAt: $now
        );

        $configRepo = new class($this->pdo, $mockConfig) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private LdapConfig $config) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig { return $this->config; }
        };

        $groupMappingRepo = new class($this->pdo) extends LdapGroupMappingRepository {
            public function findAllByConfigId(int $configId): array { return []; }
        };

        $existingUser = new User(
            id: 42,
            roleId: 2,
            role: UserRole::REQUESTER,
            roleName: 'Requester',
            username: 'max.mustermann',
            email: 'old.email@test.lan',
            passwordHash: 'dummy',
            firstName: 'Max',
            lastName: 'Alt',
            department: 'Alte Abt',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'ldap',
            ldapGuid: '99999999-9999-9999-9999-999999999999'
        );

        $updatedData = [];
        $userRepo = new class($this->pdo, $existingUser, $updatedData) extends UserRepository {
            public function __construct(PDO $pdo, private User $user, public array &$updated) { parent::__construct($pdo); }
            public function findByLdapGuid(string $guid): ?User {
                return $guid === $this->user->ldapGuid ? $this->user : null;
            }
            public function findById(int $id): ?User {
                if (!empty($this->updated)) {
                    return new User(
                        id: $id,
                        roleId: $this->updated['roleId'],
                        role: UserRole::REQUESTER,
                        roleName: 'Requester',
                        username: $this->user->username,
                        email: $this->updated['email'],
                        passwordHash: 'dummy',
                        firstName: $this->updated['firstName'],
                        lastName: $this->updated['lastName'],
                        department: $this->updated['department'],
                        phone: $this->updated['phone'],
                        isActive: true,
                        isAnonymized: false,
                        anonymizedAt: null,
                        failedLoginAttempts: 0,
                        lockedUntil: null,
                        lastLoginAt: null,
                        createdAt: $this->user->createdAt,
                        updatedAt: $this->user->updatedAt,
                        authSource: 'ldap'
                    );
                }
                return $this->user;
            }
            public function updateLdapUserData(
                int $userId,
                string $email,
                string $firstName,
                string $lastName,
                ?string $department,
                ?string $phone,
                int $roleId,
                string $ldapDn,
                DateTimeImmutable $nowUtc
            ): void {
                $this->updated = compact('userId', 'email', 'firstName', 'lastName', 'department', 'phone', 'roleId', 'ldapDn');
            }
            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $loginAtUtc): void {}
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.create']; }
        };

        $client = new LdapClientService();
        LdapClientService::setMockHandler(function (string $method, array $args) {
            if ($method === 'authenticate') return true;
            if ($method === 'findUserByUsername') {
                return new LdapUserRecord(
                    guid: '99999999-9999-9999-9999-999999999999',
                    dn: 'CN=Max Mustermann,OU=Users,DC=test,DC=lan',
                    username: 'max.mustermann',
                    email: 'max.neu@test.lan',
                    firstName: 'Max',
                    lastName: 'Mustermann-Neu',
                    department: 'Zentrale IT',
                    phone: '+49 89 123456',
                    groups: [],
                    isActive: true
                );
            }
            return null;
        });

        $ldapAuthService = new LdapAuthService(
            $this->pdo,
            $configRepo,
            $groupMappingRepo,
            $userRepo,
            $auditLogger,
            $client,
            $this->clock,
            $this->createMockRoleRepository()
        );

        $res = $ldapAuthService->attemptLdapLogin('max.mustermann', 'pass', '127.0.0.1', 'CLI');

        $this->assertTrue($res !== null, 'Login muss erfolgreich sein');
        $this->assertSame('max.neu@test.lan', $res['user']->email, 'E-Mail muss synchronisiert worden sein');
        $this->assertSame('Max Mustermann-Neu', $res['user']->fullName(), 'Name muss synchronisiert worden sein');

        LdapClientService::setMockHandler(null);
    }

    private function testLdapSyncServiceFullRun(): void
    {
        $now = $this->clock->now();
        $recordedAuditLogs = [];
        $auditLogRepo = $this->createMockAuditLogRepo($recordedAuditLogs);
        $auditLogger = new AuditLoggerService($auditLogRepo, $this->clock);

        $mockConfig = new LdapConfig(
            id: 1,
            isEnabled: true,
            serverName: 'Domain Controller',
            host: 'dc.test.lan',
            port: 636,
            encryption: LdapEncryption::LDAPS,
            verifyCert: true,
            caCertPath: null,
            bindDn: 'CN=svc',
            bindPasswordEncrypted: Crypto::encrypt('secret'),
            baseDn: 'OU=Users',
            userSearchFilter: '(&(objectClass=user)(sAMAccountName={username}))',
            userSyncFilter: '(&(objectClass=user))',
            groupBaseDn: 'OU=Groups',
            groupSearchFilter: '(&(objectClass=group))',
            groupMemberAttribute: 'member',
            attributeMapping: [],
            defaultRoleId: 2,
            jitProvisioning: true,
            syncOnLogin: true,
            deactivateMissingUsers: true,
            lastSyncAt: null,
            lastSyncStatus: null,
            lastSyncMessage: null,
            createdAt: $now,
            updatedAt: $now
        );

        $updatedStatus = [];
        $configRepo = new class($this->pdo, $mockConfig, $updatedStatus) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private LdapConfig $config, public array &$status) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig { return $this->config; }
            public function updateSyncStatus(int $id, LdapSyncStatus $status, ?string $message, DateTimeImmutable $syncedAt): void {
                $this->status = ['id' => $id, 'status' => $status, 'message' => $message];
            }
        };

        $groupMappingRepo = new class($this->pdo) extends LdapGroupMappingRepository {
            public function findAllByConfigId(int $configId): array { return []; }
        };

        // Existing local LDAP users: one will be updated, one will be missing (should be deactivated)
        $existingUser1 = new User(
            id: 10, roleId: 2, role: UserRole::REQUESTER, roleName: 'Requester',
            username: 'user.active', email: 'active@test.lan', passwordHash: 'hash',
            firstName: 'Active', lastName: 'User', department: 'IT', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, authSource: 'ldap',
            ldapGuid: 'guid-user-1'
        );

        $existingUserMissing = new User(
            id: 11, roleId: 2, role: UserRole::REQUESTER, roleName: 'Requester',
            username: 'user.missing', email: 'missing@test.lan', passwordHash: 'hash',
            firstName: 'Missing', lastName: 'User', department: 'HR', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, authSource: 'ldap',
            ldapGuid: 'guid-user-missing'
        );

        $deactivatedIds = [];
        $createdUsers = [];
        $updatedUsers = [];

        $userRepo = new class($this->pdo, [$existingUser1, $existingUserMissing], $deactivatedIds, $createdUsers, $updatedUsers) extends UserRepository {
            public function __construct(
                PDO $pdo,
                private array $allLdap,
                public array &$deactivated,
                public array &$created,
                public array &$updated
            ) { parent::__construct($pdo); }

            public function findAllLdapUsers(): array {
                return $this->allLdap;
            }
            public function createLdapUser(
                string $username, string $email, string $firstName, string $lastName,
                ?string $department, ?string $phone, int $roleId, string $ldapGuid,
                string $ldapDn, DateTimeImmutable $nowUtc
            ): int {
                $id = 100 + count($this->created);
                $this->created[$id] = compact('username', 'email', 'firstName', 'lastName', 'ldapGuid');
                return $id;
            }
            public function updateLdapUserData(
                int $userId, string $email, string $firstName, string $lastName,
                ?string $department, ?string $phone, int $roleId, string $ldapDn,
                DateTimeImmutable $nowUtc
            ): void {
                $this->updated[$userId] = compact('email', 'firstName', 'lastName');
            }
            public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void {
                $this->deactivated[] = $userId;
            }
        };

        // Mock LDAP query returning: user1 (active) and user2 (brand new)
        $client = new LdapClientService();
        LdapClientService::setMockHandler(function (string $method, array $args) {
            if ($method === 'searchUsers') {
                return [
                    new LdapUserRecord(
                        guid: 'guid-user-1',
                        dn: 'CN=User 1,OU=Users,DC=test',
                        username: 'user.active',
                        email: 'active.new@test.lan',
                        firstName: 'Active',
                        lastName: 'User-Updated',
                        groups: [],
                        isActive: true
                    ),
                    new LdapUserRecord(
                        guid: 'guid-user-2',
                        dn: 'CN=User 2,OU=Users,DC=test',
                        username: 'user.new',
                        email: 'new@test.lan',
                        firstName: 'New',
                        lastName: 'User',
                        groups: [],
                        isActive: true
                    ),
                ];
            }
            return null;
        });

        $syncService = new LdapSyncService(
            $this->pdo,
            $configRepo,
            $groupMappingRepo,
            $userRepo,
            $auditLogger,
            $client,
            $this->clock,
            $this->createMockRoleRepository()
        );

        $result = $syncService->sync(1);

        $this->assertSame(1, $result->usersImported, '1 Benutzer neu importiert');
        $this->assertSame(1, $result->usersUpdated, '1 Benutzer aktualisiert');
        $this->assertSame(1, $result->usersDeactivated, '1 entfallener Benutzer deaktiviert');
        $this->assertTrue(in_array(11, $deactivatedIds, true), 'User 11 muss deaktiviert worden sein');
        $this->assertTrue($result->isSuccess(), 'Sync muss Status SUCCESS haben');

        // Verify audit log has no plain passwords
        foreach ($recordedAuditLogs as $log) {
            if ($log->newValues !== null) {
                $this->assertFalse(isset($log->newValues['bind_password']) && $log->newValues['bind_password'] !== '********', 'Passwörter dürfen niemals im Audit-Log stehen');
            }
        }

        LdapClientService::setMockHandler(null);
    }

    private function testGroupMappingPriorityResolution(): void
    {
        $now = $this->clock->now();

        $config = new LdapConfig(
            id: 1, isEnabled: true, serverName: 'DC', host: 'dc', port: 636,
            encryption: LdapEncryption::LDAPS, verifyCert: true, caCertPath: null,
            bindDn: null, bindPasswordEncrypted: null, baseDn: 'OU=Users',
            userSearchFilter: '', userSyncFilter: '', groupBaseDn: null,
            groupSearchFilter: '', groupMemberAttribute: 'member',
            attributeMapping: [], defaultRoleId: 2, jitProvisioning: true,
            syncOnLogin: true, deactivateMissingUsers: false,
            lastSyncAt: null, lastSyncStatus: null, lastSyncMessage: null,
            createdAt: $now, updatedAt: $now
        );

        $mappingLow = new LdapGroupMapping(
            id: 1, ldapConfigId: 1, groupDn: 'CN=SG_Users,DC=lan', groupName: 'SG_Users',
            targetRoleId: 2, targetServiceCenterId: null, priority: 5, createdAt: $now, updatedAt: $now
        );
        $mappingHigh = new LdapGroupMapping(
            id: 2, ldapConfigId: 1, groupDn: 'CN=SG_Admins,DC=lan', groupName: 'SG_Admins',
            targetRoleId: 1, targetServiceCenterId: null, priority: 50, createdAt: $now, updatedAt: $now
        );

        $mappings = [$mappingHigh, $mappingLow]; // Sorted by priority DESC

        $userInBoth = new LdapUserRecord(
            guid: 'g1', dn: 'CN=Test', username: 'test', email: 'test@lan',
            firstName: 'T', lastName: 'U',
            groups: ['CN=SG_Users,DC=lan', 'CN=SG_Admins,DC=lan']
        );

        $ref = new ReflectionClass(LdapSyncService::class);
        $method = $ref->getMethod('resolveRoleId');
        $method->setAccessible(true);

        $dummySyncService = new LdapSyncService(
            $this->pdo,
            new LdapConfigRepository($this->pdo),
            new LdapGroupMappingRepository($this->pdo),
            new UserRepository($this->pdo),
            new AuditLoggerService(new AuditLogRepository($this->pdo), $this->clock),
            new LdapClientService(),
            $this->clock
        );

        $resolvedRole = $method->invoke($dummySyncService, $config, $mappings, $userInBoth);
        $this->assertSame(1, $resolvedRole, 'Höhere Priorität (50 = Admin) muss gewinnen');
    }

    private function createMockRoleRepository(): \App\Repositories\RoleRepository
    {
        $now = $this->clock->now();
        return new class($this->pdo, $now) extends \App\Repositories\RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?\App\Models\Role {
                return match ($id) {
                    1 => new \App\Models\Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $this->now, []),
                    2 => new \App\Models\Role(2, 'teamlead', 'Teamlead', null, true, UserRole::TEAMLEAD, $this->now, ['ticket.work']),
                    3 => new \App\Models\Role(3, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $this->now, ['ticket.work']),
                    4 => new \App\Models\Role(4, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->now, ['ticket.create']),
                    default => new \App\Models\Role($id, 'custom_' . $id, 'Custom', null, false, UserRole::AGENT, $this->now, ['ticket.work']),
                };
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
    }

    private function createMockAuditLogRepo(array &$storage): AuditLogRepository
    {
        return new class($this->pdo, $storage) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logs) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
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
            $expStr = is_scalar($expected) ? (string)$expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string)$actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist nicht null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new LdapIntegrationTest())->runAll();
}
