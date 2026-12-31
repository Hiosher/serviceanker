<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\DTOs\Scim\CreateScimTokenDto;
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
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für die automatisierte Benutzer- und Gruppen-Provisionierung nach SCIM 2.0 (RFC 7643 / RFC 7644) (F-038).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Authentifiziert IdP-Clients (Microsoft Entra ID, Okta, Keycloak) über SHA-256-gehashte Bearer-Tokens.
 * - Verarbeitet `Users`- und `Groups`-Operationen (inkl. `PATCHOp`) atomar und schützt das letzte aktive
 *   Administrator-Konto vor Deaktivierung oder Löschung durch den externen Identity Provider.
 */
class ScimProvisioningService
{
    private DateTimeZone $utc;
    private ?PDO $pdo;
    private ScimTokenRepository $scimTokenRepository;
    private ScimMappingRepository $scimMappingRepository;
    private UserRepository $userRepository;
    private RoleRepository $roleRepository;
    private AuditLoggerService $auditLogger;
    private ModuleManagementService $moduleService;
    private ClockInterface $clock;

    public function __construct(
        ?PDO $pdo = null,
        ?ScimTokenRepository $scimTokenRepository = null,
        ?ScimMappingRepository $scimMappingRepository = null,
        ?UserRepository $userRepository = null,
        ?RoleRepository $roleRepository = null,
        ?AuditLoggerService $auditLogger = null,
        ?ModuleManagementService $moduleService = null,
        ?ClockInterface $clock = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                   = $resolvedPdo;
        $this->clock                 = $clock ?? new SystemClock();
        $this->scimTokenRepository   = $scimTokenRepository ?? ($this->pdo !== null ? new ScimTokenRepository($this->pdo) : null);
        $this->scimMappingRepository = $scimMappingRepository ?? ($this->pdo !== null ? new ScimMappingRepository($this->pdo) : null);
        $this->userRepository        = $userRepository ?? ($this->pdo !== null ? new UserRepository($this->pdo) : null);
        $this->roleRepository        = $roleRepository ?? ($this->pdo !== null ? new RoleRepository($this->pdo) : null);
        $this->auditLogger           = $auditLogger ?? ($this->pdo !== null ? new AuditLoggerService(new AuditLogRepository($this->pdo), $this->clock) : null);
        $this->moduleService         = $moduleService ?? new ModuleManagementService($this->pdo);
    }

    /**
     * Prüft, ob das SCIM 2.0 Modul aktiviert ist.
     * Wirft eine standardkonforme SCIM-Exception mit Status 503 bei Inaktivität.
     */
    public function checkModuleEnabled(): void
    {
        if (!$this->moduleService->isEnabled(SystemModule::SCIM)) {
            throw new ScimException(
                'Das Modul \'SCIM 2.0 Enterprise Identity Provisioning\' ist derzeit in den Systemeinstellungen deaktiviert.',
                503,
                'module_disabled'
            );
        }
    }

    /**
     * Validiert ein eingehendes SCIM Bearer-Token gegen die SHA-256 Hash-Tabelle.
     */
    public function authenticateBearer(?string $header): ScimApiToken
    {
        $this->checkModuleEnabled();

        if ($header === null || trim($header) === '') {
            throw new ScimException('Kein Autorisierungs-Header übergeben.', 401);
        }

        $token = trim($header);
        if (str_starts_with(strtolower($token), 'bearer ')) {
            $token = trim(substr($token, 7));
        }

        if ($token === '') {
            throw new ScimException('Leeres SCIM Bearer-Token.', 401);
        }

        $tokenHash = hash('sha256', $token);
        $tokenRecord = $this->scimTokenRepository->findByTokenHash($tokenHash);

        if ($tokenRecord === null) {
            throw new ScimException('Ungültiges SCIM Bearer-Token.', 401);
        }

        if (!hash_equals($tokenRecord->tokenHash, $tokenHash)) {
            throw new ScimException('Token-Validierung fehlgeschlagen.', 401);
        }

        $now = $this->clock->now();
        if (!$tokenRecord->isValid($now)) {
            if ($tokenRecord->isExpired($now)) {
                throw new ScimException('Das SCIM Bearer-Token ist abgelaufen.', 401);
            }
            throw new ScimException('Das SCIM Bearer-Token ist deaktiviert oder widerrufen.', 401);
        }

        // Nutzungszeitpunkt aktualisieren
        $this->scimTokenRepository->recordUsage($tokenRecord->id, $now);

        return $tokenRecord;
    }

    /**
     * Erstellt ein neues SCIM-Token für Administratoren.
     *
     * @return array{token: ScimApiToken, plainTextToken: string}
     */
    public function createToken(CreateScimTokenDto $dto, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        if (trim($dto->name) === '') {
            throw new ValidationException('Der Name für das SCIM-Token darf nicht leer sein.');
        }

        $plainTextToken = 'scim_' . bin2hex(random_bytes(24));
        $tokenHash      = hash('sha256', $plainTextToken);
        $tokenPrefix    = substr($plainTextToken, 0, 10) . '...';

        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $token = $this->scimTokenRepository->create($dto, $tokenHash, $tokenPrefix);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'scim_token',
                entityId:    $token->id,
                action:      'scim_token_created',
                oldValues:   null,
                newValues:   [
                    'name'         => $token->name,
                    'token_prefix' => $tokenPrefix,
                    'expires_at'   => $token->expiresAt?->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return [
                'token'          => $token,
                'plainTextToken' => $plainTextToken,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Widerruft ein SCIM-Token.
     */
    public function revokeToken(int $tokenId, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $token = $this->scimTokenRepository->findById($tokenId);
        if ($token === null) {
            throw new NotFoundException('SCIM-Token nicht gefunden.');
        }

        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->scimTokenRepository->revoke($tokenId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'scim_token',
                entityId:    $tokenId,
                action:      'scim_token_revoked',
                oldValues:   ['is_active' => $token->isActive],
                newValues:   ['is_active' => false],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<ScimApiToken>
     */
    public function getAllTokens(): array
    {
        return $this->scimTokenRepository->findAll();
    }

    /**
     * @return list<ScimGroupMapping>
     */
    public function getAllGroupMappings(): array
    {
        return $this->scimMappingRepository->findAll();
    }

    public function createGroupMapping(CreateScimGroupMappingDto $dto, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): ScimGroupMapping
    {
        $groupName = trim($dto->scimGroupName);
        if ($groupName === '') {
            throw new ValidationException('Der IdP-Gruppenname darf nicht leer sein.');
        }

        $existing = $this->scimMappingRepository->findByGroupName($groupName);
        if ($existing !== null) {
            throw new ValidationException("Für die IdP-Gruppe '{$groupName}' existiert bereits ein Mapping.");
        }

        $role = $this->roleRepository->findById($dto->targetRoleId);
        if ($role === null) {
            throw new ValidationException('Die ausgewählte Zielrolle existiert nicht.');
        }

        if ($this->isPrivilegedRole($role)) {
            throw new ValidationException('Privilegierte Systemrollen (Administrator/Revisor) sowie Rollen mit 4AP-Berechtigungen dürfen nicht über SCIM-Gruppenmappings zugewiesen werden.');
        }

        // SA-AUD-H03: Vertrauliche Service-Center dürfen nicht automatisch über SCIM-Gruppenmappings zugeordnet werden
        if ($dto->targetServiceCenterId !== null && $dto->targetServiceCenterId > 0 && $this->pdo !== null) {
            try {
                $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
                $center = $scRepo->findById($dto->targetServiceCenterId);
                if ($center !== null && $center->isConfidential) {
                    throw new ValidationException(Translator::trans('admin_settings.scim.flash.confidential_mapping_sc'));
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable) {
                if (DatabaseConnection::isRealConnection($this->pdo)) {
                    throw new ValidationException(Translator::trans('admin_settings.scim.flash.confidential_mapping_sc'));
                }
            }
        }

        $mapping = $this->scimMappingRepository->create($dto);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'scim_group_mapping',
            entityId:    $mapping->id,
            action:      'scim_mapping_created',
            oldValues:   null,
            newValues:   [
                'scim_group_name'          => $mapping->scimGroupName,
                'target_role_id'           => $mapping->targetRoleId,
                'target_service_center_id' => $mapping->targetServiceCenterId,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return $mapping;
    }

    public function deleteGroupMapping(int $mappingId, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $mapping = $this->scimMappingRepository->findById($mappingId);
        if ($mapping === null) {
            throw new NotFoundException('Gruppen-Mapping nicht gefunden.');
        }

        $this->scimMappingRepository->delete($mappingId);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'scim_group_mapping',
            entityId:    $mappingId,
            action:      'scim_mapping_deleted',
            oldValues:   [
                'scim_group_name' => $mapping->scimGroupName,
                'target_role_id'  => $mapping->targetRoleId,
            ],
            newValues:   null,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));
    }

    // =========================================================================
    // SCIM 2.0 Metadaten & Discovery (RFC 7643 & RFC 7644)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function getServiceProviderConfig(string $baseUrl): array
    {
        $this->checkModuleEnabled();

        return [
            'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'],
            'documentationUri' => 'https://github.com/serviceanker/serviceanker',
            'patch' => [
                'supported' => true,
            ],
            'bulk' => [
                'supported' => false,
                'maxOperations' => 0,
                'maxPayloadSize' => 0,
            ],
            'filter' => [
                'supported' => true,
                'maxResults' => 100,
            ],
            'changePassword' => [
                'supported' => false,
            ],
            'sort' => [
                'supported' => false,
            ],
            'etag' => [
                'supported' => false,
            ],
            'authenticationSchemes' => [
                [
                    'name'        => 'OAuth Bearer Token',
                    'description' => 'Authentifizierung mittels statischem SCIM Bearer Token (SHA-256 Hash)',
                    'specUri'     => 'https://tools.ietf.org/html/rfc6750',
                    'type'        => 'oauthbearertoken',
                    'primary'     => true,
                ],
            ],
            'meta' => [
                'location'     => rtrim($baseUrl, '/') . '/api/scim/v2/ServiceProviderConfig',
                'resourceType' => 'ServiceProviderConfig',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSchemas(): array
    {
        $this->checkModuleEnabled();

        return [
            'schemas'      => ['urn:ietf:params:scim:api:messages:2.0:ListResponse'],
            'totalResults' => 2,
            'startIndex'   => 1,
            'itemsPerPage' => 2,
            'Resources'    => [
                $this->getUserSchemaDefinition(),
                $this->getGroupSchemaDefinition(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSchema(string $id): ?array
    {
        $this->checkModuleEnabled();

        if ($id === 'urn:ietf:params:scim:schemas:core:2.0:User' || strtolower($id) === 'user') {
            return $this->getUserSchemaDefinition();
        }
        if ($id === 'urn:ietf:params:scim:schemas:core:2.0:Group' || strtolower($id) === 'group') {
            return $this->getGroupSchemaDefinition();
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getResourceTypes(string $baseUrl): array
    {
        $this->checkModuleEnabled();

        return [
            'schemas'      => ['urn:ietf:params:scim:api:messages:2.0:ListResponse'],
            'totalResults' => 2,
            'startIndex'   => 1,
            'itemsPerPage' => 2,
            'Resources'    => [
                $this->getResourceType('User', $baseUrl),
                $this->getResourceType('Group', $baseUrl),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getResourceType(string $id, string $baseUrl): ?array
    {
        $this->checkModuleEnabled();
        $base = rtrim($baseUrl, '/');

        if (strcasecmp($id, 'User') === 0) {
            return [
                'schemas'     => ['urn:ietf:params:scim:schemas:core:2.0:ResourceType'],
                'id'          => 'User',
                'name'        => 'User',
                'endpoint'    => '/Users',
                'description' => 'ServiceAnker Benutzerkonto',
                'schema'      => 'urn:ietf:params:scim:schemas:core:2.0:User',
                'meta'        => [
                    'location'     => "{$base}/api/scim/v2/ResourceTypes/User",
                    'resourceType' => 'ResourceType',
                ],
            ];
        }

        if (strcasecmp($id, 'Group') === 0) {
            return [
                'schemas'     => ['urn:ietf:params:scim:schemas:core:2.0:ResourceType'],
                'id'          => 'Group',
                'name'        => 'Group',
                'endpoint'    => '/Groups',
                'description' => 'ServiceAnker ITIL-Rolle / Service-Center Gruppe',
                'schema'      => 'urn:ietf:params:scim:schemas:core:2.0:Group',
                'meta'        => [
                    'location'     => "{$base}/api/scim/v2/ResourceTypes/Group",
                    'resourceType' => 'ResourceType',
                ],
            ];
        }

        return null;
    }

    // =========================================================================
    // SCIM 2.0 User Operations (RFC 7644)
    // =========================================================================

    /**
     * Liefert eine gefilterte und paginierte Benutzerliste (RFC 7644 Section 3.4.2).
     *
     * @return array<string, mixed>
     */
    public function listUsers(?string $filter, int $startIndex, int $count, string $baseUrl): array
    {
        $this->checkModuleEnabled();

        $startIndex = max(1, $startIndex);
        $count = max(1, min(100, $count));
        $offset = $startIndex - 1;

        [$attr, $val] = $this->parseFilter($filter);

        $users = $this->userRepository->searchUsersForScim($attr, $val, $offset, $count);
        $total = $this->userRepository->countUsersForScim($attr, $val);

        $resources = [];
        foreach ($users as $user) {
            $resources[] = $this->formatScimUser($user, $baseUrl);
        }

        return [
            'schemas'      => ['urn:ietf:params:scim:api:messages:2.0:ListResponse'],
            'totalResults' => $total,
            'startIndex'   => $startIndex,
            'itemsPerPage' => count($resources),
            'Resources'    => $resources,
        ];
    }

    /**
     * Liefert einen einzelnen Benutzer (RFC 7644 Section 3.4.1).
     *
     * @return array<string, mixed>
     */
    public function getUser(int $id, string $baseUrl): array
    {
        $this->checkModuleEnabled();

        $user = $this->userRepository->findById($id);
        if ($user === null || $user->isAnonymized || $user->authSource !== 'scim') {
            throw new ScimException("Benutzer mit ID {$id} wurde nicht gefunden.", 404);
        }

        return $this->formatScimUser($user, $baseUrl);
    }

    /**
     * Erstellt einen neuen Benutzer via SCIM 2.0 (RFC 7644 Section 3.3).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createUser(array $payload, string $baseUrl, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        $this->checkModuleEnabled();

        $userName = trim((string) ($payload['userName'] ?? ''));
        if ($userName === '') {
            throw new ScimException('Attribut \'userName\' ist erforderlich.', 400, 'invalidValue');
        }

        $externalId = isset($payload['externalId']) ? trim((string) $payload['externalId']) : null;
        if ($externalId === '') {
            $externalId = null;
        }

        // Uniqueness Prüfung für externalId
        if ($externalId !== null) {
            $existingExt = $this->userRepository->findByScimExternalId($externalId);
            if ($existingExt !== null) {
                throw new ScimException("Ein Benutzer mit externalId '{$externalId}' existiert bereits.", 409, 'uniqueness');
            }
        }

        // Uniqueness Prüfung für userName
        $existingName = $this->userRepository->findByUsername($userName);
        if ($existingName !== null) {
            throw new ScimException("Ein Benutzer mit userName '{$userName}' existiert bereits.", 409, 'uniqueness');
        }

        // E-Mail ermitteln
        $email = $this->extractEmail($payload, $userName);

        // Name ermitteln
        $nameData = $payload['name'] ?? [];
        $firstName = trim((string) ($nameData['givenName'] ?? ''));
        $lastName  = trim((string) ($nameData['familyName'] ?? ''));
        if ($firstName === '' && $lastName === '') {
            $displayName = trim((string) ($payload['displayName'] ?? ''));
            if ($displayName !== '') {
                $parts = explode(' ', $displayName, 2);
                $firstName = $parts[0];
                $lastName  = $parts[1] ?? '';
            } else {
                $firstName = $userName;
                $lastName  = '';
            }
        }

        $department = isset($payload['department']) ? trim((string) $payload['department']) : null;
        $phone = $this->extractPhone($payload);
        $active = isset($payload['active']) ? (bool) $payload['active'] : true;

        // Rollen- und Service-Center-Mapping
        $roleId = $this->resolveTargetRoleId($payload);
        $scId   = $this->resolveTargetServiceCenterId($payload);

        $now = $this->clock->now();

        $this->pdo?->beginTransaction();
        try {
            $newUserId = $this->userRepository->createScimUser(
                username:       $userName,
                email:          $email,
                firstName:      $firstName,
                lastName:       $lastName,
                department:     $department,
                phone:          $phone,
                roleId:         $roleId,
                scimExternalId: $externalId,
                isActive:       $active,
                nowUtc:         $now
            );

            // Optional: In Service-Center eintragen falls gemappt
            if ($scId !== null && $this->pdo !== null) {
                $this->assignUserServiceCenter($newUserId, $scId);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $newUserId,
                action:      'scim_user_created',
                oldValues:   null,
                newValues:   [
                    'username'         => $userName,
                    'email'            => $email,
                    'scim_external_id' => $externalId,
                    'role_id'          => $roleId,
                    'is_active'        => $active,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo?->commit();
        } catch (Throwable $e) {
            if ($this->pdo?->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $createdUser = $this->userRepository->findById($newUserId);
        if ($createdUser === null) {
            throw new ScimException('Fehler beim Abrufen des neu erstellten Benutzers.', 500);
        }

        return $this->formatScimUser($createdUser, $baseUrl);
    }

    /**
     * Vollständige Aktualisierung (PUT) via SCIM 2.0 (RFC 7644 Section 3.5.1).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateUser(int $id, array $payload, string $baseUrl, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        $this->checkModuleEnabled();

        $user = $this->userRepository->findById($id);
        if ($user === null || $user->isAnonymized || $user->authSource !== 'scim') {
            throw new ScimException("Benutzer mit ID {$id} wurde nicht gefunden.", 404);
        }

        $externalId = isset($payload['externalId']) ? trim((string) $payload['externalId']) : $user->scimExternalId;
        if ($externalId === '') {
            $externalId = null;
        }

        // Uniqueness Prüfung bei geänderter externalId
        if ($externalId !== null && $externalId !== $user->scimExternalId) {
            $existing = $this->userRepository->findByScimExternalId($externalId);
            if ($existing !== null && $existing->id !== $id) {
                throw new ScimException("Ein Benutzer mit externalId '{$externalId}' existiert bereits.", 409, 'uniqueness');
            }
        }

        $email = $this->extractEmail($payload, $user->email);
        $nameData = $payload['name'] ?? [];
        $firstName = isset($nameData['givenName']) ? trim((string) $nameData['givenName']) : $user->firstName;
        $lastName  = isset($nameData['familyName']) ? trim((string) $nameData['familyName']) : $user->lastName;
        $department = isset($payload['department']) ? trim((string) $payload['department']) : $user->department;
        $phone = $this->extractPhone($payload) ?? $user->phone;

        $targetActive = isset($payload['active']) ? (bool) $payload['active'] : $user->isActive;

        // Bestehende Rolle beibehalten, wenn PUT kein groups-Attribut sendet
        $targetRoleId = array_key_exists('groups', $payload)
            ? $this->resolveTargetRoleId($payload)
            : $user->roleId;
        $targetScId   = $this->resolveTargetServiceCenterId($payload);

        // 4AP- & Lockout-Schutz auch bei Rollenherabstufung eines echten Systemadministrators via SCIM (SEC-02)
        if ($user->isActive && $user->isSystemAdmin() && $targetRoleId !== $user->roleId) {
            $newRole = $this->roleRepository->findById($targetRoleId);
            if ($newRole === null || $newRole->slug !== 'admin') {
                if ($this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
                    throw new ScimException('Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip).', 400);
                }
            }
        }

        $now = $this->clock->now();

        $this->pdo?->beginTransaction();
        try {
            // Prüfung auf Statusänderung (Aktivierung / Deaktivierung)
            if ($user->isActive && !$targetActive) {
                // 4AP- & Lockout-Schutz: Mindestens zwei aktive Systemadministratoren erforderlich
                if ($user->isSystemAdmin() && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
                    throw new ScimException('Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip).', 400);
                }
                $this->userRepository->reassignOpenTickets($user->id, null);
                $this->userRepository->deactivateUser($user->id, $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'scim_user_disabled',
                    oldValues:   ['is_active' => true],
                    newValues:   ['is_active' => false],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            } elseif (!$user->isActive && $targetActive) {
                $this->userRepository->setUserActiveStatus($user->id, true, $actorUserId, $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'scim_user_enabled',
                    oldValues:   ['is_active' => false],
                    newValues:   ['is_active' => true],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            }

            $this->userRepository->updateScimUserData(
                userId:         $user->id,
                email:          $email,
                firstName:      $firstName,
                lastName:       $lastName,
                department:     $department,
                phone:          $phone,
                roleId:         $targetRoleId,
                scimExternalId: $externalId,
                nowUtc:         $now
            );

            if ($this->pdo !== null) {
                $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
                if ($targetScId !== null) {
                    $this->assignUserServiceCenter($user->id, $targetScId);
                    $scRepo->revokeManagedMembershipsNotIn($user->id, 'scim', [$targetScId]);
                } elseif (array_key_exists('groups', $payload)) {
                    $scRepo->revokeManagedMembershipsNotIn($user->id, 'scim', []);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $user->id,
                action:      'scim_user_updated',
                oldValues:   [
                    'email'            => $user->email,
                    'first_name'       => $user->firstName,
                    'last_name'        => $user->lastName,
                    'department'       => $user->department,
                    'scim_external_id' => $user->scimExternalId,
                    'role_id'          => $user->roleId,
                ],
                newValues:   [
                    'email'            => $email,
                    'first_name'       => $firstName,
                    'last_name'        => $lastName,
                    'department'       => $department,
                    'scim_external_id' => $externalId,
                    'role_id'          => $targetRoleId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo?->commit();
        } catch (Throwable $e) {
            if ($this->pdo?->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $updated = $this->userRepository->findById($id);
        return $this->formatScimUser($updated ?? $user, $baseUrl);
    }

    /**
     * Partielle Aktualisierung (PATCH) via SCIM 2.0 (RFC 7644 Section 3.5.2).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function patchUser(int $id, array $payload, string $baseUrl, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        $this->checkModuleEnabled();

        $user = $this->userRepository->findById($id);
        if ($user === null || $user->isAnonymized || $user->authSource !== 'scim') {
            throw new ScimException("Benutzer mit ID {$id} wurde nicht gefunden.", 404);
        }

        $operations = $payload['Operations'] ?? [];
        if (!is_array($operations) || empty($operations)) {
            throw new ScimException('Keine Operationen (Operations) im PATCH-Payload enthalten.', 400, 'noTarget');
        }

        $now = $this->clock->now();

        $newActive = null;
        $newFirstName = null;
        $newLastName  = null;
        $newEmail     = null;
        $newPhone     = null;
        $phoneSet     = false;
        $newDept      = null;
        $deptSet      = false;
        $newExtId     = null;
        $extIdSet     = false;

        foreach ($operations as $op) {
            if (!is_array($op)) {
                throw new ScimException('Ungültige PATCH-Operation.', 400, 'invalidSyntax');
            }
            $action = strtolower((string) ($op['op'] ?? 'replace'));
            $path   = isset($op['path']) ? trim((string) $op['path']) : null;
            $val    = $op['value'] ?? null;

            if (!in_array($action, ['replace', 'add', 'remove'], true)) {
                throw new ScimException("Nicht unterstützte PATCH-Operation '{$action}'.", 400, 'invalidSyntax');
            }

            if ($action === 'remove') {
                if ($path === null || $path === '') {
                    throw new ScimException('PATCH-Operation "remove" erfordert ein path-Attribut.', 400, 'noTarget');
                }
                $lowerPath = strtolower($path);
                if ($lowerPath === 'username' || str_starts_with($lowerPath, 'emails')) {
                    throw new ScimException("Pflichtattribut '{$path}' kann nicht entfernt werden.", 400, 'mutability');
                }
                if ($lowerPath === 'department') {
                    $deptSet = true;
                    $newDept = null;
                } elseif (str_starts_with($lowerPath, 'phonenumbers') || $lowerPath === 'phone') {
                    $phoneSet = true;
                    $newPhone = null;
                } elseif ($lowerPath === 'externalid') {
                    $extIdSet = true;
                    $newExtId = null;
                }
                continue;
            }

            // Fall 1: Pfad ist 'active'
            if ($path !== null && strcasecmp($path, 'active') === 0) {
                $newActive = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                continue;
            }

            // Fall 2: value ist ein Map mit 'active' (Microsoft Entra ID / Okta Standard)
            if (is_array($val) && array_key_exists('active', $val)) {
                $newActive = filter_var($val['active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }

            // Fall 3: Attribute in path oder value Map
            if ($path !== null) {
                $lowerPath = strtolower($path);
                match ($lowerPath) {
                    'name.givenname'  => $newFirstName = is_string($val) ? trim($val) : null,
                    'name.familyname' => $newLastName  = is_string($val) ? trim($val) : null,
                    'department'      => (static function () use ($val, &$newDept, &$deptSet): void {
                        $deptSet = true;
                        $newDept = is_string($val) ? trim($val) : null;
                    })(),
                    'externalid'      => (static function () use ($val, &$newExtId, &$extIdSet): void {
                        $extIdSet = true;
                        $newExtId = is_string($val) && trim($val) !== '' ? trim($val) : null;
                    })(),
                    default           => null,
                };
                if (str_starts_with($lowerPath, 'emails')) {
                    if (is_string($val)) {
                        $newEmail = trim($val);
                    } elseif (is_array($val) && isset($val['value'])) {
                        $newEmail = trim((string) $val['value']);
                    }
                }
                if (str_starts_with($lowerPath, 'phonenumbers') || $lowerPath === 'phone') {
                    $phoneSet = true;
                    if (is_string($val)) {
                        $newPhone = trim($val) !== '' ? trim($val) : null;
                    } elseif (is_array($val) && isset($val['value'])) {
                        $newPhone = trim((string) $val['value']) !== '' ? trim((string) $val['value']) : null;
                    }
                }
            } elseif (is_array($val)) {
                if (isset($val['name']['givenName'])) {
                    $newFirstName = trim((string) $val['name']['givenName']);
                }
                if (isset($val['name']['familyName'])) {
                    $newLastName = trim((string) $val['name']['familyName']);
                }
                if (array_key_exists('department', $val)) {
                    $deptSet = true;
                    $newDept = is_string($val['department']) ? trim($val['department']) : null;
                }
                if (array_key_exists('externalId', $val)) {
                    $extIdSet = true;
                    $newExtId = is_string($val['externalId']) && trim($val['externalId']) !== '' ? trim($val['externalId']) : null;
                }
                if (isset($val['phoneNumbers']) || isset($val['phone'])) {
                    $phoneSet = true;
                    $newPhone = $this->extractPhone($val);
                }
            }
        }

        if ($extIdSet && $newExtId !== null && $newExtId !== $user->scimExternalId) {
            $existingExt = $this->userRepository->findByScimExternalId($newExtId);
            if ($existingExt !== null && $existingExt->id !== $user->id) {
                throw new ScimException("Ein Benutzer mit externalId '{$newExtId}' existiert bereits.", 409, 'uniqueness');
            }
        }

        $this->pdo?->beginTransaction();
        try {
            // 1. Statuswechsel verarbeiten
            if ($newActive !== null) {
                if ($user->isActive && !$newActive) {
                    // 4AP- & Lockout-Schutz: Mindestens zwei aktive Systemadministratoren erforderlich
                    if ($user->isSystemAdmin() && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
                        throw new ScimException('Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip).', 400);
                    }
                    $this->userRepository->reassignOpenTickets($user->id, null);
                    $this->userRepository->deactivateUser($user->id, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'user',
                        entityId:    $user->id,
                        action:      'scim_user_disabled',
                        oldValues:   ['is_active' => true],
                        newValues:   ['is_active' => false],
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    ));
                } elseif (!$user->isActive && $newActive) {
                    $this->userRepository->setUserActiveStatus($user->id, true, $actorUserId, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'user',
                        entityId:    $user->id,
                        action:      'scim_user_enabled',
                        oldValues:   ['is_active' => false],
                        newValues:   ['is_active' => true],
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    ));
                }
            }

            // 2. Attributänderungen verarbeiten
            $effectiveDept = $deptSet ? $newDept : $user->department;
            $effectivePhone = $phoneSet ? $newPhone : $user->phone;
            $effectiveExtId = $extIdSet ? $newExtId : $user->scimExternalId;

            if ($newFirstName !== null || $newLastName !== null || $newEmail !== null || $deptSet || $phoneSet || $extIdSet) {
                $this->userRepository->updateScimUserData(
                    userId:         $user->id,
                    email:          $newEmail ?? $user->email,
                    firstName:      $newFirstName ?? $user->firstName,
                    lastName:       $newLastName ?? $user->lastName,
                    department:     $effectiveDept,
                    phone:          $effectivePhone,
                    roleId:         null,
                    scimExternalId: $effectiveExtId,
                    nowUtc:         $now
                );

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'scim_user_updated',
                    oldValues:   [
                        'first_name' => $user->firstName,
                        'last_name'  => $user->lastName,
                        'email'      => $user->email,
                        'department' => $user->department,
                    ],
                    newValues:   [
                        'first_name' => $newFirstName ?? $user->firstName,
                        'last_name'  => $newLastName ?? $user->lastName,
                        'email'      => $newEmail ?? $user->email,
                        'department' => $effectiveDept,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            }

            $this->pdo?->commit();
        } catch (Throwable $e) {
            if ($this->pdo?->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $fresh = $this->userRepository->findById($id);
        return $this->formatScimUser($fresh ?? $user, $baseUrl);
    }

    /**
     * Soft-Deaktivierung (DELETE) via SCIM 2.0 (RFC 7644 Section 3.6).
     */
    public function deleteUser(int $id, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $this->checkModuleEnabled();

        $user = $this->userRepository->findById($id);
        if ($user === null || $user->isAnonymized || $user->authSource !== 'scim') {
            throw new ScimException("Benutzer mit ID {$id} wurde nicht gefunden.", 404);
        }

        if ($user->isSystemAdmin() && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
            throw new ScimException('Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip).', 400);
        }

        $now = $this->clock->now();

        $this->pdo?->beginTransaction();
        try {
            $this->userRepository->reassignOpenTickets($user->id, null);
            $this->userRepository->deactivateUser($user->id, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $user->id,
                action:      'scim_user_disabled',
                oldValues:   ['is_active' => $user->isActive],
                newValues:   ['is_active' => false],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo?->commit();
        } catch (Throwable $e) {
            if ($this->pdo?->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // SCIM 2.0 Group Operations (RFC 7644 Section 3.4)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function listGroups(?string $filter, int $startIndex, int $count, string $baseUrl): array
    {
        $this->checkModuleEnabled();

        $startIndex = max(1, $startIndex);
        $count = max(1, min(100, $count));

        $roles = $this->roleRepository->findAll();
        $total = count($roles);

        $sliced = array_slice($roles, $startIndex - 1, $count);
        $resources = [];
        foreach ($sliced as $role) {
            $resources[] = $this->formatScimGroup($role, $baseUrl);
        }

        return [
            'schemas'      => ['urn:ietf:params:scim:api:messages:2.0:ListResponse'],
            'totalResults' => $total,
            'startIndex'   => $startIndex,
            'itemsPerPage' => count($resources),
            'Resources'    => $resources,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getGroup(int $id, string $baseUrl): array
    {
        $this->checkModuleEnabled();

        $role = $this->roleRepository->findById($id);
        if ($role === null) {
            throw new ScimException("Gruppe mit ID {$id} wurde nicht gefunden.", 404);
        }

        return $this->formatScimGroup($role, $baseUrl);
    }

    // =========================================================================
    // Hilfsfunktionen & Schema-Serialisierer
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function formatScimUser(User $user, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');

        $emails = [];
        if ($user->email !== '') {
            $emails[] = [
                'value'   => $user->email,
                'type'    => 'work',
                'primary' => true,
            ];
        }

        $phoneNumbers = [];
        if ($user->phone !== null && $user->phone !== '') {
            $phoneNumbers[] = [
                'value' => $user->phone,
                'type'  => 'work',
            ];
        }

        return [
            'schemas'    => ['urn:ietf:params:scim:schemas:core:2.0:User'],
            'id'         => (string) $user->id,
            'externalId' => $user->scimExternalId,
            'userName'   => $user->username,
            'name'       => [
                'formatted'  => $user->fullName(),
                'familyName' => $user->lastName,
                'givenName'  => $user->firstName,
            ],
            'displayName'  => $user->fullName() !== '' ? $user->fullName() : $user->username,
            'active'       => $user->isActive,
            'emails'       => $emails,
            'phoneNumbers' => $phoneNumbers,
            'department'   => $user->department,
            'groups'       => [
                [
                    'value'   => (string) $user->roleId,
                    'display' => $user->roleName,
                    '$ref'    => "{$base}/api/scim/v2/Groups/{$user->roleId}",
                ],
            ],
            'meta' => [
                'resourceType' => 'User',
                'created'      => $user->createdAt->setTimezone($this->utc)->format('Y-m-d\TH:i:s\Z'),
                'lastModified' => $user->updatedAt->setTimezone($this->utc)->format('Y-m-d\TH:i:s\Z'),
                'location'     => "{$base}/api/scim/v2/Users/{$user->id}",
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatScimGroup(Role $role, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');

        // Zugeordnete Benutzer für diese Rolle ermitteln
        $members = [];
        if ($this->pdo !== null) {
            $stmt = $this->pdo->prepare("
                SELECT `id`, `username`, `first_name`, `last_name`
                FROM `users`
                WHERE `role_id` = :role_id AND `is_active` = 1 AND `is_anonymized` = 0 AND `auth_source` = 'scim'
                ORDER BY `id` ASC
                LIMIT 100
            ");
            $stmt->execute([':role_id' => $role->id]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                $members[] = [
                    'value'   => (string) $row['id'],
                    'display' => $name !== '' ? $name : (string) $row['username'],
                    '$ref'    => "{$base}/api/scim/v2/Users/{$row['id']}",
                ];
            }
        }

        return [
            'schemas'     => ['urn:ietf:params:scim:schemas:core:2.0:Group'],
            'id'          => (string) $role->id,
            'displayName' => $role->name,
            'members'     => $members,
            'meta'        => [
                'resourceType' => 'Group',
                'location'     => "{$base}/api/scim/v2/Groups/{$role->id}",
            ],
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function parseFilter(?string $filter): array
    {
        if ($filter === null || trim($filter) === '') {
            return [null, null];
        }

        // Unterstützt z. B.:
        // userName eq "max.mustermann"
        // externalId eq "entra-id-123"
        // emails[type eq "work"].value eq "max@example.com"
        if (preg_match('/^\s*([a-zA-Z0-9_.\[\]"]+)\s+eq\s+["\']([^"\']+)["\']\s*$/i', trim($filter), $matches)) {
            $attr = strtolower($matches[1]);
            $val  = trim($matches[2]);

            if (str_contains($attr, 'email')) {
                return ['email', $val];
            }
            if ($attr === 'username') {
                return ['username', $val];
            }
            if ($attr === 'externalid') {
                return ['externalid', $val];
            }
        }

        throw new ScimException("Nicht unterstützter SCIM-Filter '{$filter}'.", 400, 'invalidFilter');
    }

    private function extractEmail(array $payload, string $fallback): string
    {
        if (isset($payload['emails']) && is_array($payload['emails'])) {
            foreach ($payload['emails'] as $em) {
                if (is_array($em) && !empty($em['value'])) {
                    return trim((string) $em['value']);
                }
            }
        }
        if (isset($payload['email']) && is_string($payload['email'])) {
            return trim($payload['email']);
        }
        return $fallback;
    }

    private function extractPhone(array $payload): ?string
    {
        if (isset($payload['phoneNumbers']) && is_array($payload['phoneNumbers'])) {
            foreach ($payload['phoneNumbers'] as $pn) {
                if (is_array($pn) && !empty($pn['value'])) {
                    return trim((string) $pn['value']);
                }
            }
        }
        if (isset($payload['phone']) && is_string($payload['phone'])) {
            return trim($payload['phone']);
        }
        return null;
    }

    private function resolveTargetRoleId(array $payload): int
    {
        // 1. Prüfen auf IdP Gruppen-Mappings
        if (isset($payload['groups']) && is_array($payload['groups'])) {
            foreach ($payload['groups'] as $group) {
                $groupName = null;
                if (is_string($group)) {
                    $groupName = $group;
                } elseif (is_array($group)) {
                    $groupName = $group['display'] ?? $group['value'] ?? null;
                }

                if ($groupName !== null && is_string($groupName)) {
                    $mapping = $this->scimMappingRepository->findByGroupName($groupName);
                    if ($mapping !== null) {
                        $mappedRole = $this->roleRepository->findById($mapping->targetRoleId);
                        if ($mappedRole !== null && !$this->isPrivilegedRole($mappedRole)) {
                            return $mapping->targetRoleId;
                        }
                    }
                }
            }
        }

        // 2. Fallback: Requester-Rolle (Fail-Closed, falls nicht vorhanden)
        $requesterRole = $this->roleRepository->findBySlug('requester');
        if ($requesterRole === null) {
            throw new ScimException('Standardrolle "requester" nicht gefunden.', 500);
        }
        return $requesterRole->id;
    }

    private function isPrivilegedRole(Role $role): bool
    {
        if (
            in_array($role->baseRole, [UserRole::ADMIN, UserRole::REVISOR], true)
            || in_array($role->slug, ['admin', 'revisor'], true)
        ) {
            return true;
        }

        $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
                if ($stmt !== false) {
                    $dbSlugs = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    if ($dbSlugs !== []) {
                        $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbSlugs)));
                    }
                }
            } catch (Throwable) {
                // Fallback auf Konstantenliste bei Mock-PDO ohne permissions-Tabelle
            }
        }

        $perms = $role->permissionSlugs;
        if ($perms === []) {
            try {
                $perms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
            } catch (Throwable) {
                // Fail-Closed: bei Fehler Rolle konservativ als privilegiert werten
                return true;
            }
        }

        return array_intersect($perms, $dualControlSlugs) !== [];
    }

    private function resolveTargetServiceCenterId(array $payload): ?int
    {
        if (isset($payload['groups']) && is_array($payload['groups'])) {
            foreach ($payload['groups'] as $group) {
                $groupName = null;
                if (is_string($group)) {
                    $groupName = $group;
                } elseif (is_array($group)) {
                    $groupName = $group['display'] ?? $group['value'] ?? null;
                }

                if ($groupName !== null && is_string($groupName)) {
                    $mapping = $this->scimMappingRepository->findByGroupName($groupName);
                    if ($mapping !== null && $mapping->targetServiceCenterId !== null) {
                        return $mapping->targetServiceCenterId;
                    }
                }
            }
        }
        return null;
    }

    private function assignUserServiceCenter(
        int $userId,
        int $serviceCenterId,
        \App\Enums\ServiceCenterMemberRole $memberRole = \App\Enums\ServiceCenterMemberRole::AGENT,
    ): void {
        if ($this->pdo === null) {
            return;
        }

        // SA-AUD-H03 Defense-in-Depth: Vertrauliche Service-Center niemals automatisch per SCIM zuweisen
        try {
            $confStmt = $this->pdo->prepare("SELECT `is_confidential` FROM `service_centers` WHERE `id` = :sc_id LIMIT 1");
            if ($confStmt !== false && $confStmt->execute([':sc_id' => $serviceCenterId])) {
                $isConf = $confStmt->fetchColumn();
                if ($isConf !== false && (int) $isConf === 1) {
                    error_log("[ScimProvisioningService] Skipping automatic SCIM assignment to confidential service center #{$serviceCenterId} for user #{$userId}.");
                    return;
                }
            }
        } catch (Throwable) {
            if (DatabaseConnection::isRealConnection($this->pdo)) {
                return;
            }
        }

        // F-095 Fail-Closed: SCIM vergibt `lead` niemals an Nicht-Staff oder Read-Only-Rollen
        $effectiveRole = $memberRole;
        if ($effectiveRole === \App\Enums\ServiceCenterMemberRole::LEAD) {
            $user = $this->userRepository->findById($userId);
            if ($user === null || !$user->role->isStaff() || $user->role->isReadOnly()) {
                $effectiveRole = \App\Enums\ServiceCenterMemberRole::AGENT;
            }
        }

        $check = $this->pdo->prepare("
            SELECT 1
            FROM `service_center_users`
            WHERE `service_center_id` = :sc_id
              AND `user_id` = :user_id
        ");
        $check->execute([
            ':sc_id'   => $serviceCenterId,
            ':user_id' => $userId,
        ]);
        if ($check->fetchColumn() !== false) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`, `source`)
                VALUES (:sc_id, :user_id, 1, :member_role, 'scim')
            ");
            $stmt->execute([
                ':sc_id'       => $serviceCenterId,
                ':user_id'     => $userId,
                ':member_role' => $effectiveRole->value,
            ]);
        } catch (Throwable) {
            try {
                // Fallback für ältere Test-Schemas ohne Spalte source
                $stmt = $this->pdo->prepare("
                    INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`)
                    VALUES (:sc_id, :user_id, 1, :member_role)
                ");
                $stmt->execute([
                    ':sc_id'       => $serviceCenterId,
                    ':user_id'     => $userId,
                    ':member_role' => $effectiveRole->value,
                ]);
            } catch (Throwable) {
                // Fallback für ältere Test-Schemas ohne Spalte member_role
                $stmt = $this->pdo->prepare("
                    INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`)
                    VALUES (:sc_id, :user_id, 1)
                ");
                $stmt->execute([
                    ':sc_id'   => $serviceCenterId,
                    ':user_id' => $userId,
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getUserSchemaDefinition(): array
    {
        return [
            'id'          => 'urn:ietf:params:scim:schemas:core:2.0:User',
            'name'        => 'User',
            'description' => 'User Account',
            'attributes'  => [
                ['name' => 'userName', 'type' => 'string', 'multiValued' => false, 'required' => true],
                ['name' => 'externalId', 'type' => 'string', 'multiValued' => false, 'required' => false],
                ['name' => 'name', 'type' => 'complex', 'multiValued' => false, 'required' => false],
                ['name' => 'displayName', 'type' => 'string', 'multiValued' => false, 'required' => false],
                ['name' => 'active', 'type' => 'boolean', 'multiValued' => false, 'required' => false],
                ['name' => 'emails', 'type' => 'complex', 'multiValued' => true, 'required' => false],
                ['name' => 'phoneNumbers', 'type' => 'complex', 'multiValued' => true, 'required' => false],
                ['name' => 'department', 'type' => 'string', 'multiValued' => false, 'required' => false],
                ['name' => 'groups', 'type' => 'complex', 'multiValued' => true, 'required' => false],
            ],
            'meta' => [
                'resourceType' => 'Schema',
                'location'     => '/api/scim/v2/Schemas/urn:ietf:params:scim:schemas:core:2.0:User',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getGroupSchemaDefinition(): array
    {
        return [
            'id'          => 'urn:ietf:params:scim:schemas:core:2.0:Group',
            'name'        => 'Group',
            'description' => 'Group',
            'attributes'  => [
                ['name' => 'displayName', 'type' => 'string', 'multiValued' => false, 'required' => true],
                ['name' => 'members', 'type' => 'complex', 'multiValued' => true, 'required' => false],
            ],
            'meta' => [
                'resourceType' => 'Schema',
                'location'     => '/api/scim/v2/Schemas/urn:ietf:params:scim:schemas:core:2.0:Group',
            ],
        ];
    }
}

