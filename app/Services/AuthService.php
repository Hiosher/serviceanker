<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateUserRequestDto;
use App\DTOs\LoginRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\OidcConfigRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Zentraler Authentifizierungs- und Benutzer-Anlage-Service (Architekturregel 5).
 *
 * Kapselt:
 * - Lokale Passwort-Authentifizierung (`Argon2id` / `Bcrypt`) sowie transparentes Fallback auf LDAP/Active Directory
 * - Brute-Force-Schutz: Automatische Kontosperrung für 15 Minuten nach 5 aufeinanderfolgenden Fehlversuchen
 * - Rollenbasierte MFA-/TOTP-Erzwingung (`enforceMfaRoles` bzw. benutzerindividuelles TOTP)
 * - Lückenlose Auditierung sämtlicher Login-Erfolge, Fehlversuche, Kontosperrungen und Logouts
 */
final readonly class AuthService
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES     = 15;
    public const MAX_PASSWORD_BYTES   = 128;
    // Konstanter Bcrypt-Dummy-Hash zur Verhinderung von Timing-Side-Channels bei unbekannten Benutzernamen
    private const DUMMY_PASSWORD_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(
        private PDO $pdo,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?LdapAuthService $ldapAuthService = null,
        private ?OidcConfigRepository $oidcConfigRepository = null,
    ) {}

    /**
     * Authentifiziert einen Benutzer, prüft Brute-Force-Sperren und protokolliert
     * jeden Versuch revisionssicher in einer Datenbank-Transaktion (Architekturregel 5).
     *
     * @return array{user: User, permissions: list<string>}
     */
    public function authenticate(LoginRequestDto $dto): array
    {
        $identifier = trim($dto->identifier);
        if ($identifier === '' || $dto->password === '') {
            throw new ValidationException('Bitte Benutzername/E-Mail und Passwort eingeben.', [
                'identifier' => 'Pflichtfeld',
            ]);
        }

        // Schutz vor Passwort-Hashing-CPU-DoS (LOW-03)
        if (strlen($dto->password) > self::MAX_PASSWORD_BYTES) {
            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        $user = $this->userRepository->findByIdentifier($identifier);
        $now  = $this->clock->now();

        if ($user === null) {
            if ($this->ldapAuthService !== null) {
                $ldapResult = $this->ldapAuthService->attemptLdapLogin(
                    $identifier,
                    $dto->password,
                    $dto->ipAddress,
                    $dto->userAgent,
                    deferLoginRecord: true
                );
                if ($ldapResult !== null) {
                    if ($this->requiresMfa($ldapResult['user'])) {
                        return [
                            'user'         => $ldapResult['user'],
                            'permissions'  => [],
                            'mfa_required' => true,
                        ];
                    }
                    $this->userRepository->recordSuccessfulLogin($ldapResult['user']->id, $now);
                    return $ldapResult;
                }
            }
            // Timing-Safe Dummy-Hash-Prüfung gegen Benutzername-Enumeration
            password_verify($dto->password, self::DUMMY_PASSWORD_HASH);
            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        if (!$user->isActive || $user->isAnonymized) {
            $this->recordAuthAuditInTransaction(
                actorUserId: $user->id,
                entityId:    $user->id,
                action:      'login_blocked_inactive',
                newValues:   ['username' => $user->username, 'is_active' => $user->isActive],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            );
            // Generische Meldung + Dummy-Hash gegen Konto-Enumeration & Timing-Side-Channel (LOW-03)
            password_verify($dto->password, self::DUMMY_PASSWORD_HASH);
            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        if ($user->isLocked($now)) {
            $this->recordAuthAuditInTransaction(
                actorUserId: $user->id,
                entityId:    $user->id,
                action:      'login_blocked_locked',
                newValues:   [
                    'username'     => $user->username,
                    'locked_until' => $user->lockedUntil?->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            );
            password_verify($dto->password, self::DUMMY_PASSWORD_HASH);
            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        $passwordValid = false;
        if ($user->authSource === 'ldap' && $this->ldapAuthService !== null) {
            $ldapResult = $this->ldapAuthService->attemptLdapLogin(
                $user->username,
                $dto->password,
                $dto->ipAddress,
                $dto->userAgent,
                deferLoginRecord: true
            );
            if ($ldapResult !== null) {
                if ($this->requiresMfa($ldapResult['user'])) {
                    return [
                        'user'         => $ldapResult['user'],
                        'permissions'  => [],
                        'mfa_required' => true,
                    ];
                }
                $this->userRepository->recordSuccessfulLogin($ldapResult['user']->id, $now);
                return $ldapResult;
            }
        } else {
            $passwordValid = password_verify($dto->password, $user->passwordHash);
        }

        if (!$passwordValid) {
            $attempts    = $user->failedLoginAttempts + 1;
            $lockedUntil = null;
            $action      = 'login_failed';

            if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                $lockedUntil = $now->modify('+' . self::LOCKOUT_MINUTES . ' minutes');
                $action      = 'account_locked';
            }

            $this->pdo->beginTransaction();
            try {
                $this->userRepository->updateFailedLoginState($user->id, $attempts, $lockedUntil);
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $user->id,
                    entityType:  'auth',
                    entityId:    $user->id,
                    action:      $action,
                    oldValues:   ['failed_login_attempts' => $user->failedLoginAttempts],
                    newValues:   [
                        'failed_login_attempts' => $attempts,
                        'locked_until'          => $lockedUntil?->format('Y-m-d H:i:s'),
                    ],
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

            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        // Prüfe MFA-Zwang (aktives TOTP oder erzwungene Rolle in oidc_configs)
        if ($this->requiresMfa($user)) {
            return [
                'user'         => $user,
                'permissions'  => [],
                'mfa_required' => true,
            ];
        }

        // Erfolgreicher Login: Fehlversuche zurücksetzen & Audit-Log atomar schreiben
        $this->pdo->beginTransaction();
        try {
            $this->userRepository->recordSuccessfulLogin($user->id, $now);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'auth',
                entityId:    $user->id,
                action:      'login_succeeded',
                oldValues:   null,
                newValues:   [
                    'username' => $user->username,
                    'role'     => $user->role->value,
                ],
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

        $permissions = \App\Core\DemoMode::filterRuntimePermissions(
            $this->userRepository->findPermissionSlugsByRoleId($user->roleId)
        );
        $updatedUser = $this->userRepository->findById($user->id) ?? $user;

        return [
            'user'        => $updatedUser,
            'permissions' => $permissions,
        ];
    }

    public function recordLogout(int $userId, string $ipAddress, string $userAgent): void
    {
        $this->recordAuthAuditInTransaction(
            actorUserId: $userId,
            entityId:    $userId,
            action:      'logout',
            newValues:   null,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        );
    }

    /**
     * Legt einen neuen Benutzer inklusive Audit-Log-Eintrag atomar in einer Transaktion an.
     */
    public function createUser(CreateUserRequestDto $dto): User
    {
        $errors = [];
        $username  = trim($dto->username);
        $email     = trim($dto->email);
        $firstName = trim($dto->firstName);
        $lastName  = trim($dto->lastName);

        if ($username === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $errors['username'] = 'Benutzername muss zwischen 3 und 50 Zeichen lang sein (a-z, 0-9, ., _, -).';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Bitte eine gültige E-Mail-Adresse angeben.';
        }
        if (strlen($dto->plainPassword) < 8) {
            $errors['password'] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif (strlen($dto->plainPassword) > self::MAX_PASSWORD_BYTES) {
            $errors['password'] = 'Das Passwort darf maximal ' . self::MAX_PASSWORD_BYTES . ' Zeichen lang sein.';
        }
        if ($firstName === '' || $lastName === '') {
            $errors['name'] = 'Vor- und Nachname sind Pflichtfelder.';
        }

        if ($errors !== []) {
            throw new ValidationException('Bitte Eingaben überprüfen.', $errors);
        }

        if ($this->userRepository->existsByUsernameOrEmail($username, $email)) {
            throw new ValidationException('Benutzername oder E-Mail-Adresse ist bereits vergeben.', [
                'username' => 'Bereits vergeben',
            ]);
        }

        $roleId = $dto->roleId ?? $this->userRepository->findRoleIdByRole($dto->role);
        if ($roleId === null) {
            throw new RuntimeException("Rolle nicht in der Datenbank gefunden.");
        }

        // 4-Augen-Prinzip auch bei Neuanlage durch bestehende Administratoren erzwingen
        $intendedRoleId = $roleId;
        $requiresDualControl = false;
        if ($dto->actorUserId > 0) {
            if ($dto->role === UserRole::ADMIN || $dto->role === UserRole::REVISOR) {
                $requiresDualControl = true;
            } else {
                $targetPerms = $this->userRepository->findPermissionSlugsByRoleId($intendedRoleId);
                $dualControlSlugs = [];
                try {
                    $dcStmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
                    if ($dcStmt !== false) {
                        $dualControlSlugs = array_values(array_map('strval', $dcStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    }
                } catch (Throwable) {
                    $dualControlSlugs = [];
                }
                if ($dualControlSlugs === []) {
                    $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
                }
                if (array_intersect($targetPerms, $dualControlSlugs) !== []) {
                    $requiresDualControl = true;
                }
            }

            $actorIsSystemAdmin = ($dto->actorBaseRole === null || $dto->actorBaseRole === UserRole::ADMIN);
            if ($dto->actorBaseRole === UserRole::ADMIN && $dto->actorUserId > 0) {
                $actorUser = $this->userRepository->findById($dto->actorUserId);
                if ($actorUser !== null && $actorUser->id === $dto->actorUserId && !$actorUser->isSystemAdmin()) {
                    $actorIsSystemAdmin = false;
                }
            }
            if (!$actorIsSystemAdmin && $requiresDualControl) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Benutzer mit privilegierten Zielrollen anlegen.'
                );
            }

            if ($requiresDualControl) {
                $requesterRoleId = $this->userRepository->findRoleIdByRole(UserRole::REQUESTER);
                if ($requesterRoleId === null) {
                    throw new ValidationException('Privilegierte Rollen können nur über das Vier-Augen-Prinzip vergeben werden.');
                }
                $roleId = $requesterRoleId;
            }
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $passwordHash = password_hash($dto->plainPassword, $algo);
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $newUserId = $this->userRepository->insert(
                roleId:       $roleId,
                username:     $username,
                email:        $email,
                passwordHash: $passwordHash,
                firstName:    $firstName,
                lastName:     $lastName,
                department:   $dto->department !== '' ? $dto->department : null,
                phone:        $dto->phone !== '' ? $dto->phone : null,
                nowUtc:       $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'user',
                entityId:    $newUserId,
                action:      'created',
                oldValues:   null,
                newValues:   [
                    'username'   => $username,
                    'email'      => $email,
                    'role'       => $requiresDualControl ? UserRole::REQUESTER->value : $dto->role->value,
                    'first_name' => $firstName,
                    'last_name'  => $lastName,
                    'department' => $dto->department,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($requiresDualControl) {
                $grantRepo = new PermissionGrantRequestRepository($this->pdo);
                $reqId = $grantRepo->insertRoleAssignment(new RequestRoleAssignmentGrantDto(
                    roleId:            $intendedRoleId,
                    targetUserId:      $newUserId,
                    requestedByUserId: $dto->actorUserId,
                    reason:            "Erstzuweisung zur privilegierten 4AP-Rolle bei Benutzeranlage",
                    ipAddress:         $dto->ipAddress,
                    userAgent:         $dto->userAgent,
                ), $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'permission_grant_request',
                    entityId:    $reqId,
                    action:      'role_assignment_requested',
                    oldValues:   ['current_role_id' => $roleId],
                    newValues:   [
                        'target_role_id'        => $intendedRoleId,
                        'target_user_id'        => $newUserId,
                        'grant_type'            => PermissionGrantType::ROLE_ASSIGNMENT->value,
                        'requires_dual_control' => true,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $created = $this->userRepository->findById($newUserId);
        if ($created === null) {
            throw new RuntimeException('Angelegter Benutzer konnte nicht geladen werden.');
        }

        return $created;
    }

    /**
     * @return list<User>
     */
    public function listAllUsers(): array
    {
        return $this->userRepository->findAll();
    }

    public function countActiveUsers(): int
    {
        return $this->userRepository->countAllActive();
    }

    private function requiresMfa(User $user): bool
    {
        if ($user->totpEnabled) {
            return true;
        }
        if ($this->oidcConfigRepository !== null) {
            $oidcConfig = $this->oidcConfigRepository->get();
            if ($oidcConfig !== null && in_array($user->roleSlug, $oidcConfig->enforceMfaRoles, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed>|null $newValues
     */
    private function recordAuthAuditInTransaction(
        ?int $actorUserId,
        int $entityId,
        string $action,
        ?array $newValues,
        string $ipAddress,
        string $userAgent,
    ): void {
        $this->pdo->beginTransaction();
        try {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'auth',
                entityId:    $entityId,
                action:      $action,
                oldValues:   null,
                newValues:   $newValues,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
