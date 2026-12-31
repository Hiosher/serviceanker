<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class UserRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findByIdentifier(string $identifier): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`username` = :username OR u.`email` = :email
            LIMIT 1
        ");
        $stmt->execute([
            ':username' => $identifier,
            ':email'    => $identifier,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<User>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            ORDER BY u.`id` ASC
        ");

        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }

        return $users;
    }

    /**
     * Gibt alle aktiven, nicht anonymisierten Benutzer zurück.
     *
     * @return list<User>
     */
    public function findAllActive(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`is_active` = 1
              AND u.`is_anonymized` = 0
            ORDER BY u.`first_name` ASC, u.`last_name` ASC
        ");

        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }

        return $users;
    }

    /**
     * Gibt alle aktiven IT-Support-Bearbeiter (Agent, Teamlead, Admin) für Ticket-Zuweisungen zurück.
     *
     * @return list<User>
     */
    public function findAssignableStaff(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`is_active` = 1
              AND u.`is_anonymized` = 0
              AND (r.`slug` IN ('agent', 'teamlead', 'admin') OR r.`base_role` IN ('agent', 'teamlead', 'admin'))
            ORDER BY u.`first_name` ASC, u.`last_name` ASC
        ");

        $staff = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $staff[] = $this->hydrate($row);
        }

        return $staff;
    }

    /**
     * @return list<User>
     */
    public function findByFilters(
        ?bool $isActive = null,
        ?int $roleId = null,
        ?string $authSource = null,
        ?string $search = null,
        ?int $limit = null,
        int $offset = 0,
    ): array {
        $sql = "
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE 1=1
        ";
        $params = [];
        $this->appendUserFilters($sql, $params, $isActive, $roleId, $authSource, $search);

        $sql .= " ORDER BY u.`id` ASC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }

        return $users;
    }

    /**
     * Zählt Benutzer mit identischen Filterbedingungen für serverseitige Paginierung (F-101).
     */
    public function countByFilters(
        ?bool $isActive = null,
        ?int $roleId = null,
        ?string $authSource = null,
        ?string $search = null,
    ): int {
        $sql = "SELECT COUNT(*) FROM `users` u WHERE 1=1";
        $params = [];
        $this->appendUserFilters($sql, $params, $isActive, $roleId, $authSource, $search);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function appendUserFilters(
        string &$sql,
        array &$params,
        ?bool $isActive,
        ?int $roleId,
        ?string $authSource,
        ?string $search,
    ): void {
        if ($isActive !== null) {
            $sql .= " AND u.`is_active` = :is_active";
            $params[':is_active'] = $isActive ? 1 : 0;
        }

        if ($roleId !== null && $roleId > 0) {
            $sql .= " AND u.`role_id` = :role_id";
            $params[':role_id'] = $roleId;
        }

        if ($authSource !== null && $authSource !== '') {
            $sql .= " AND u.`auth_source` = :auth_source";
            $params[':auth_source'] = $authSource;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $sql .= " AND (u.`username` LIKE :q1 ESCAPE '!' OR u.`email` LIKE :q2 ESCAPE '!' OR u.`first_name` LIKE :q3 ESCAPE '!' OR u.`last_name` LIKE :q4 ESCAPE '!' OR u.`department` LIKE :q5 ESCAPE '!')";
            $params[':q1'] = $term;
            $params[':q2'] = $term;
            $params[':q3'] = $term;
            $params[':q4'] = $term;
            $params[':q5'] = $term;
        }
    }

    /**
     * @return list<string>
     */
    public function findPermissionSlugsByRoleId(int $roleId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT p.`slug`
            FROM `permissions` p
            INNER JOIN `role_permissions` rp ON rp.`permission_id` = p.`id`
            WHERE rp.`role_id` = :role_id
            ORDER BY p.`slug` ASC
        ");
        $stmt->execute([':role_id' => $roleId]);

        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findRoleIdByRole(UserRole $role): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `roles` WHERE `slug` = :slug LIMIT 1");
        $stmt->execute([':slug' => $role->value]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    public function existsByUsernameOrEmail(string $username, string $email): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `users`
            WHERE `username` = :username OR `email` = :email
        ");
        $stmt->execute([
            ':username' => $username,
            ':email'    => $email,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `users`
            WHERE (`username` = :username OR `email` = :email)
              AND `id` != :exclude_id
        ");
        $stmt->execute([
            ':username'   => $username,
            ':email'      => $email,
            ':exclude_id' => $excludeUserId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function insert(
        int $roleId,
        string $username,
        string $email,
        string $passwordHash,
        string $firstName,
        string $lastName,
        ?string $department,
        ?string $phone,
        DateTimeImmutable $nowUtc,
        string $authSource = 'local'
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`,
                `auth_source`,
                `username`,
                `email`,
                `password_hash`,
                `first_name`,
                `last_name`,
                `department`,
                `phone`,
                `is_active`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :role_id,
                :auth_source,
                :username,
                :email,
                :password_hash,
                :first_name,
                :last_name,
                :department,
                :phone,
                1,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':role_id'       => $roleId,
            ':auth_source'   => $authSource,
            ':username'      => $username,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
            ':first_name'    => $firstName,
            ':last_name'     => $lastName,
            ':department'    => $department,
            ':phone'         => $phone,
            ':created_at'    => $timestamp,
            ':updated_at'    => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateProfileAndRole(
        int $userId,
        string $username,
        string $email,
        string $firstName,
        string $lastName,
        int $roleId,
        ?string $department,
        ?string $phone,
        ?string $passwordHash,
        bool $mustChangePassword,
        DateTimeImmutable $nowUtc
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        if ($passwordHash !== null && $passwordHash !== '') {
            $stmt = $this->pdo->prepare("
                UPDATE `users`
                SET `username` = :username,
                    `email` = :email,
                    `first_name` = :first_name,
                    `last_name` = :last_name,
                    `role_id` = :role_id,
                    `department` = :department,
                    `phone` = :phone,
                    `password_hash` = :password_hash,
                    `must_change_password` = :must_change_password,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':username'             => $username,
                ':email'                => $email,
                ':first_name'           => $firstName,
                ':last_name'            => $lastName,
                ':role_id'              => $roleId,
                ':department'           => $department,
                ':phone'                => $phone,
                ':password_hash'        => $passwordHash,
                ':must_change_password' => $mustChangePassword ? 1 : 0,
                ':updated_at'           => $timestamp,
                ':id'                   => $userId,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                UPDATE `users`
                SET `username` = :username,
                    `email` = :email,
                    `first_name` = :first_name,
                    `last_name` = :last_name,
                    `role_id` = :role_id,
                    `department` = :department,
                    `phone` = :phone,
                    `must_change_password` = :must_change_password,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':username'             => $username,
                ':email'                => $email,
                ':first_name'           => $firstName,
                ':last_name'            => $lastName,
                ':role_id'              => $roleId,
                ':department'           => $department,
                ':phone'                => $phone,
                ':must_change_password' => $mustChangePassword ? 1 : 0,
                ':updated_at'           => $timestamp,
                ':id'                   => $userId,
            ]);
        }
    }

    public function updateUserRole(int $userId, int $roleId, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `role_id` = :role_id,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':role_id'    => $roleId,
            ':updated_at' => $timestamp,
            ':id'         => $userId,
        ]);
    }

    public function updatePassword(
        int $userId,
        string $passwordHash,
        DateTimeImmutable $nowUtc,
        bool $mustChangePassword = false
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `password_hash` = :password_hash,
                `must_change_password` = :must_change_password,
                `failed_login_attempts` = 0,
                `locked_until` = NULL,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':password_hash'        => $passwordHash,
            ':must_change_password' => $mustChangePassword ? 1 : 0,
            ':updated_at'           => $timestamp,
            ':id'                   => $userId,
        ]);
    }

    public function setUserActiveStatus(
        int $userId,
        bool $isActive,
        ?int $actorUserId,
        DateTimeImmutable $nowUtc
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `is_active` = :is_active,
                `deactivated_at` = :deactivated_at,
                `deactivated_by_user_id` = :deactivated_by_user_id,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':is_active'              => $isActive ? 1 : 0,
            ':deactivated_at'         => $isActive ? null : $timestamp,
            ':deactivated_by_user_id' => $isActive ? null : $actorUserId,
            ':updated_at'             => $timestamp,
            ':id'                     => $userId,
        ]);
    }

    public function countActiveAdmins(): int
    {
        // Nur die eingebaute System-Admin-Rolle (`roles.slug = 'admin'`) zählt gegen MIN_ACTIVE_ADMINS,
        // da Custom-Rollen mit `base_role = 'admin'` keine 4AP-/System-Admin-Sonderrechte besitzen (SEC-02).
        $stmt = $this->pdo->query("
            SELECT COUNT(DISTINCT u.`id`)
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`is_active` = 1
              AND u.`is_anonymized` = 0
              AND r.`slug` = 'admin'
        ");

        return (int) $stmt->fetchColumn();
    }

    public function reassignOpenTickets(int $fromUserId, ?int $toUserId): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `assigned_agent_id` = :to_user_id
            WHERE `assigned_agent_id` = :from_user_id
              AND `status` NOT IN ('resolved', 'closed')
        ");

        $stmt->execute([
            ':to_user_id'   => $toUserId,
            ':from_user_id' => $fromUserId,
        ]);

        return $stmt->rowCount();
    }

    public function updateFailedLoginState(
        int $userId,
        int $failedAttempts,
        ?DateTimeImmutable $lockedUntilUtc
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `failed_login_attempts` = :attempts,
                `locked_until` = :locked_until
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':attempts'     => $failedAttempts,
            ':locked_until' => $lockedUntilUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'           => $userId,
        ]);
    }

    /**
     * Inkrementiert `failed_login_attempts` atomar in SQL und setzt bei Erreichen von `$maxAttempts`
     * portabel über alle DBMS `locked_until` (SA-M03: Schutz vor parallelen Brute-Force-Race-Conditions).
     *
     * @return array{attempts: int, locked: bool, locked_until: ?string}
     */
    public function incrementFailedLoginAttempt(
        int $userId,
        int $maxAttempts,
        DateTimeImmutable $lockoutUntilUtc,
        int $fallbackCurrentAttempts = 0,
    ): array {
        $lockStr = $lockoutUntilUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $incStmt = $this->pdo->prepare("
            UPDATE `users`
            SET `failed_login_attempts` = `failed_login_attempts` + 1
            WHERE `id` = :id
        ");
        $incStmt->execute([':id' => $userId]);

        $lockStmt = $this->pdo->prepare("
            UPDATE `users`
            SET `locked_until` = :locked_until
            WHERE `id` = :id
              AND `failed_login_attempts` >= :max_attempts
        ");
        $lockStmt->execute([
            ':locked_until' => $lockStr,
            ':id'           => $userId,
            ':max_attempts' => $maxAttempts,
        ]);

        $selStmt = $this->pdo->prepare("
            SELECT `failed_login_attempts`, `locked_until`
            FROM `users`
            WHERE `id` = :id
            LIMIT 1
        ");
        $selStmt->execute([':id' => $userId]);
        $row = $selStmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($row) && isset($row['failed_login_attempts'])) {
            $attempts = (int) $row['failed_login_attempts'];
            $lockedUntil = isset($row['locked_until']) && $row['locked_until'] !== '' ? (string) $row['locked_until'] : null;
            return [
                'attempts'     => $attempts,
                'locked'       => $attempts >= $maxAttempts || $lockedUntil !== null,
                'locked_until' => $lockedUntil,
            ];
        }

        $attempts = $fallbackCurrentAttempts + 1;
        $locked = $attempts >= $maxAttempts;
        return [
            'attempts'     => $attempts,
            'locked'       => $locked,
            'locked_until' => $locked ? $lockStr : null,
        ];
    }

    public function resetFailedLoginAttempts(int $userId, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `failed_login_attempts` = 0,
                `locked_until` = NULL,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':updated_at' => $timestamp,
            ':id'         => $userId,
        ]);
    }

    public function recordSuccessfulLogin(int $userId, DateTimeImmutable $loginAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `failed_login_attempts` = 0,
                `locked_until` = NULL,
                `last_login_at` = :last_login_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':last_login_at' => $loginAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'            => $userId,
        ]);
    }

    public function countAllActive(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM `users` WHERE `is_active` = 1")->fetchColumn();
    }

    public function findByLdapGuid(string $guid): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`ldap_guid` = :guid
            LIMIT 1
        ");
        $stmt->execute([':guid' => $guid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByLdapDn(string $dn): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`ldap_dn` = :dn
            LIMIT 1
        ");
        $stmt->execute([':dn' => $dn]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByUsername(string $username): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`username` = :username
            LIMIT 1
        ");
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByEmail(string $email): ?User
    {
        $clean = strtolower(trim($email));
        if ($clean === '') {
            return null;
        }
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE LOWER(u.`email`) = :email
            LIMIT 1
        ");
        $stmt->execute([':email' => $clean]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return User[]
     */
    public function findAllLdapUsers(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`auth_source` = 'ldap'
            ORDER BY u.`username` ASC
        ");

        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }
        return $users;
    }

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
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $randomSecret = bin2hex(random_bytes(32));
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $dummyPasswordHash = password_hash($randomSecret, $algo);

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`, `auth_source`, `ldap_guid`, `ldap_dn`, `ldap_synced_at`,
                `username`, `email`, `password_hash`, `first_name`, `last_name`,
                `department`, `phone`, `is_active`, `is_anonymized`,
                `failed_login_attempts`, `created_at`, `updated_at`
            ) VALUES (
                :role_id, 'ldap', :ldap_guid, :ldap_dn, :ldap_synced_at,
                :username, :email, :password_hash, :first_name, :last_name,
                :department, :phone, 1, 0,
                0, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':role_id'        => $roleId,
            ':ldap_guid'      => $ldapGuid,
            ':ldap_dn'        => $ldapDn,
            ':ldap_synced_at' => $now,
            ':username'       => $username,
            ':email'          => $email,
            ':password_hash'  => $dummyPasswordHash,
            ':first_name'     => $firstName,
            ':last_name'      => $lastName,
            ':department'     => $department,
            ':phone'          => $phone,
            ':created_at'     => $now,
            ':updated_at'     => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createOidcUser(
        string $username,
        string $email,
        string $firstName,
        string $lastName,
        ?string $department,
        ?string $phone,
        int $roleId,
        string $oidcSub,
        DateTimeImmutable $nowUtc
    ): int {
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $randomSecret = bin2hex(random_bytes(32));
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $dummyPasswordHash = password_hash($randomSecret, $algo);

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`, `auth_source`, `oidc_sub`,
                `username`, `email`, `password_hash`, `first_name`, `last_name`,
                `department`, `phone`, `is_active`, `is_anonymized`,
                `failed_login_attempts`, `created_at`, `updated_at`
            ) VALUES (
                :role_id, 'oidc', :oidc_sub,
                :username, :email, :password_hash, :first_name, :last_name,
                :department, :phone, 1, 0,
                0, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':role_id'        => $roleId,
            ':oidc_sub'       => $oidcSub,
            ':username'       => $username,
            ':email'          => $email,
            ':password_hash'  => $dummyPasswordHash,
            ':first_name'     => $firstName,
            ':last_name'      => $lastName,
            ':department'     => $department,
            ':phone'          => $phone,
            ':created_at'     => $now,
            ':updated_at'     => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createScimUser(
        string $username,
        string $email,
        string $firstName,
        string $lastName,
        ?string $department,
        ?string $phone,
        int $roleId,
        ?string $scimExternalId,
        bool $isActive,
        DateTimeImmutable $nowUtc
    ): int {
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $randomSecret = bin2hex(random_bytes(32));
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $dummyPasswordHash = password_hash($randomSecret, $algo);

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`, `auth_source`, `scim_external_id`,
                `username`, `email`, `password_hash`, `first_name`, `last_name`,
                `department`, `phone`, `is_active`, `is_anonymized`,
                `failed_login_attempts`, `created_at`, `updated_at`
            ) VALUES (
                :role_id, 'scim', :scim_external_id,
                :username, :email, :password_hash, :first_name, :last_name,
                :department, :phone, :is_active, 0,
                0, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':role_id'          => $roleId,
            ':scim_external_id' => $scimExternalId !== '' ? $scimExternalId : null,
            ':username'         => $username,
            ':email'            => $email,
            ':password_hash'    => $dummyPasswordHash,
            ':first_name'       => $firstName,
            ':last_name'        => $lastName,
            ':department'       => $department,
            ':phone'            => $phone,
            ':is_active'        => $isActive ? 1 : 0,
            ':created_at'       => $now,
            ':updated_at'       => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateScimUserData(
        int $userId,
        string $email,
        string $firstName,
        string $lastName,
        ?string $department,
        ?string $phone,
        ?int $roleId,
        ?string $scimExternalId,
        DateTimeImmutable $nowUtc
    ): void {
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $sql = "
            UPDATE `users`
            SET `email` = :email,
                `first_name` = :first_name,
                `last_name` = :last_name,
                `department` = :department,
                `phone` = :phone,
                `updated_at` = :updated_at
        ";
        $params = [
            ':id'          => $userId,
            ':email'       => $email,
            ':first_name'  => $firstName,
            ':last_name'   => $lastName,
            ':department'  => $department,
            ':phone'       => $phone,
            ':updated_at'  => $now,
        ];

        if ($roleId !== null) {
            $sql .= ", `role_id` = :role_id";
            $params[':role_id'] = $roleId;
        }

        if ($scimExternalId !== null) {
            $sql .= ", `scim_external_id` = :scim_external_id";
            $params[':scim_external_id'] = $scimExternalId !== '' ? $scimExternalId : null;
        }

        $sql .= " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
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
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `email` = :email,
                `first_name` = :first_name,
                `last_name` = :last_name,
                `department` = :department,
                `phone` = :phone,
                `role_id` = :role_id,
                `ldap_dn` = :ldap_dn,
                `ldap_synced_at` = :ldap_synced_at,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':email'          => $email,
            ':first_name'     => $firstName,
            ':last_name'      => $lastName,
            ':department'     => $department,
            ':phone'          => $phone,
            ':role_id'        => $roleId,
            ':ldap_dn'        => $ldapDn,
            ':ldap_synced_at' => $now,
            ':updated_at'     => $now,
            ':id'             => $userId,
        ]);
    }

    public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void
    {
        $now = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `is_active` = 0,
                `deactivated_at` = :deactivated_at,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':deactivated_at' => $now,
            ':updated_at'     => $now,
            ':id'             => $userId,
        ]);
    }


    /**
     * @param array<string, mixed> $row
     */
    public static function hydrateUser(array $row, ?DateTimeZone $utc = null): User
    {
        $timezone = $utc ?? new DateTimeZone('UTC');
        $roleEnum = UserRole::tryFrom((string) ($row['role_slug'] ?? ''))
            ?? (isset($row['base_role']) ? UserRole::tryFrom((string) $row['base_role']) : null)
            ?? UserRole::REQUESTER;
        $resolvedRoleSlug = isset($row['role_slug']) && trim((string) $row['role_slug']) !== ''
            ? strtolower(trim((string) $row['role_slug']))
            : $roleEnum->value;

        return new User(
            id:                  (int) $row['id'],
            roleId:              (int) $row['role_id'],
            role:                $roleEnum,
            roleName:            (string) ($row['role_name'] ?? $roleEnum->label()),
            username:            (string) $row['username'],
            email:               (string) $row['email'],
            passwordHash:        (string) ($row['password_hash'] ?? ''),
            firstName:           (string) $row['first_name'],
            lastName:            (string) $row['last_name'],
            department:          isset($row['department']) && $row['department'] !== '' ? (string) $row['department'] : null,
            phone:               isset($row['phone']) && $row['phone'] !== '' ? (string) $row['phone'] : null,
            isActive:            (bool) $row['is_active'],
            isAnonymized:        (bool) ($row['is_anonymized'] ?? false),
            anonymizedAt:        !empty($row['anonymized_at'])
                ? new DateTimeImmutable((string) $row['anonymized_at'], $timezone)
                : null,
            failedLoginAttempts: (int) ($row['failed_login_attempts'] ?? 0),
            lockedUntil:         !empty($row['locked_until'])
                ? new DateTimeImmutable((string) $row['locked_until'], $timezone)
                : null,
            lastLoginAt:         !empty($row['last_login_at'])
                ? new DateTimeImmutable((string) $row['last_login_at'], $timezone)
                : null,
            createdAt:           new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $timezone),
            updatedAt:           new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $timezone),
            authSource:          (string) ($row['auth_source'] ?? 'local'),
            mustChangePassword:  (bool) ($row['must_change_password'] ?? 0),
            deactivatedAt:       !empty($row['deactivated_at'])
                ? new DateTimeImmutable((string) $row['deactivated_at'], $timezone)
                : null,
            deactivatedByUserId: !empty($row['deactivated_by_user_id'])
                ? (int) $row['deactivated_by_user_id']
                : null,
            ldapGuid:            isset($row['ldap_guid']) && $row['ldap_guid'] !== '' ? (string) $row['ldap_guid'] : null,
            ldapDn:              isset($row['ldap_dn']) && $row['ldap_dn'] !== '' ? (string) $row['ldap_dn'] : null,
            ldapSyncedAt:        !empty($row['ldap_synced_at'])
                ? new DateTimeImmutable((string) $row['ldap_synced_at'], $timezone)
                : null,
            oidcSub:             isset($row['oidc_sub']) && $row['oidc_sub'] !== '' ? (string) $row['oidc_sub'] : null,
            scimExternalId:      isset($row['scim_external_id']) && $row['scim_external_id'] !== '' ? (string) $row['scim_external_id'] : null,
            totpSecretEncrypted: isset($row['totp_secret_encrypted']) && $row['totp_secret_encrypted'] !== '' ? (string) $row['totp_secret_encrypted'] : null,
            totpEnabled:         (bool) ($row['totp_enabled'] ?? false),
            totpRecoveryCodesHash: isset($row['totp_recovery_codes_hash']) && $row['totp_recovery_codes_hash'] !== '' ? (string) $row['totp_recovery_codes_hash'] : null,
            locale:              isset($row['locale']) && trim((string) $row['locale']) !== '' ? trim((string) $row['locale']) : null,
            roleSlug:            $resolvedRoleSlug,
            locationId:          isset($row['location_id']) && $row['location_id'] !== null && (int) $row['location_id'] > 0
                ? (int) $row['location_id']
                : null,
            locationPath:        isset($row['location_path']) && trim((string) $row['location_path']) !== ''
                ? trim((string) $row['location_path'])
                : null,
        );
    }

    public function updateLocationId(int $userId, ?int $locationId, DateTimeImmutable $nowUtc): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `users`
                SET `location_id` = :location_id,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':location_id' => $locationId !== null && $locationId > 0 ? $locationId : null,
                ':updated_at'  => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
                ':id'          => $userId,
            ]);
        } catch (\PDOException $e) {
            $msg = strtolower($e->getMessage());
            if (!str_contains($msg, 'location_id') && !str_contains($msg, 'no such column') && !str_contains($msg, 'unknown column')) {
                throw $e;
            }
        }
    }

    public function findByOidcSub(string $sub): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`oidc_sub` = :sub
            LIMIT 1
        ");
        $stmt->execute([':sub' => $sub]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function updateOidcSub(int $userId, string $sub): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `oidc_sub` = :sub,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':sub'        => $sub,
            ':updated_at' => (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s'),
            ':id'         => $userId,
        ]);
    }

    public function findByScimExternalId(string $externalId): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`scim_external_id` = :ext_id
            LIMIT 1
        ");
        $stmt->execute([':ext_id' => $externalId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function updateScimExternalId(int $userId, ?string $externalId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `scim_external_id` = :ext_id,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':ext_id'     => $externalId !== '' ? $externalId : null,
            ':updated_at' => (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s'),
            ':id'         => $userId,
        ]);
    }

    /**
     * @return list<User>
     */
    public function searchUsersForScim(?string $filterAttribute, ?string $filterValue, int $offset, int $limit): array
    {
        $sql = "
            SELECT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`is_anonymized` = 0 AND u.`auth_source` = 'scim'
        ";
        $params = [];

        if ($filterAttribute !== null && $filterValue !== null) {
            match (strtolower($filterAttribute)) {
                'username'   => $sql .= " AND LOWER(u.`username`) = LOWER(:val)",
                'email'      => $sql .= " AND LOWER(u.`email`) = LOWER(:val)",
                'externalid' => $sql .= " AND u.`scim_external_id` = :val",
                default      => null,
            };
            if (str_contains($sql, ':val')) {
                $params[':val'] = $filterValue;
            }
        }

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY u.`id` ASC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }
        return $users;
    }

    public function countUsersForScim(?string $filterAttribute, ?string $filterValue): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM `users` u
            WHERE u.`is_anonymized` = 0 AND u.`auth_source` = 'scim'
        ";
        $params = [];

        if ($filterAttribute !== null && $filterValue !== null) {
            match (strtolower($filterAttribute)) {
                'username'   => $sql .= " AND LOWER(u.`username`) = LOWER(:val)",
                'email'      => $sql .= " AND LOWER(u.`email`) = LOWER(:val)",
                'externalid' => $sql .= " AND u.`scim_external_id` = :val",
                default      => null,
            };
            if (str_contains($sql, ':val')) {
                $params[':val'] = $filterValue;
            }
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function updateTotp(int $userId, ?string $secretEncrypted, bool $enabled, ?string $recoveryCodesHash): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `totp_secret_encrypted`     = :secret,
                `totp_enabled`              = :enabled,
                `totp_recovery_codes_hash`  = :recovery_codes,
                `updated_at`                = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':secret'         => $secretEncrypted,
            ':enabled'        => $enabled ? 1 : 0,
            ':recovery_codes' => $recoveryCodesHash,
            ':updated_at'     => (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s'),
            ':id'             => $userId,
        ]);

        if (!$enabled) {
            try {
                $stmtReset = $this->pdo->prepare("UPDATE `users` SET `last_totp_time_step` = NULL WHERE `id` = :id");
                $stmtReset->execute([':id' => $userId]);
            } catch (\Throwable) {
                // Tolerieren falls Minimal-/Mock-Schema Migration 097 noch nicht enthält
            }
        }
    }

    public function resetTotp(int $userId): void
    {
        $this->updateTotp($userId, null, false, null);
    }

    /**
     * Reserviert atomar einen TOTP-Zeitschritt (floor(epoch/30)) direkt auf `users.last_totp_time_step` (SEC-05).
     *
     * @return bool|null true = Zeitschritt atomar beansprucht, false = Replay abgelehnt, null = Spalte/Tabelle fehlt (Legacy-Mock)
     */
    public function claimTotpTimeStep(int $userId, int $timeStep, DateTimeImmutable $nowUtc): ?bool
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `users`
                SET `last_totp_time_step` = :step_new,
                    `updated_at` = :updated_at
                WHERE `id` = :id
                  AND (`last_totp_time_step` IS NULL OR `last_totp_time_step` < :step_cmp)
            ");
            $stmt->execute([
                ':step_new'   => $timeStep,
                ':updated_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
                ':id'         => $userId,
                ':step_cmp'   => $timeStep,
            ]);

            return $stmt->rowCount() === 1;
        } catch (\Throwable) {
            return null;
        }
    }

    public function findRecoveryCodesHashJson(int $userId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT `totp_recovery_codes_hash` FROM `users` WHERE `id` = :id");
        $stmt->execute([':id' => $userId]);
        $rawJson = $stmt->fetchColumn();
        return (is_string($rawJson) && $rawJson !== '') ? $rawJson : null;
    }

    /**
     * Atomares Compare-and-Swap-Update für Recovery-Code-Hashes ohne Transaktionssteuerung im Repository (ARCH-10).
     */
    public function compareAndSwapRecoveryCodesHash(
        int $userId,
        string $expectedJson,
        string $newJson,
        DateTimeImmutable $nowUtc
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `totp_recovery_codes_hash` = :recovery_codes,
                `updated_at` = :updated_at
            WHERE `id` = :id
              AND `totp_recovery_codes_hash` = :expected_codes
        ");
        $stmt->execute([
            ':recovery_codes' => $newJson,
            ':updated_at'     => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'             => $userId,
            ':expected_codes' => $expectedJson,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function findLocaleById(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("SELECT `locale` FROM `users` WHERE `id` = :id LIMIT 1");
            $stmt->execute([':id' => $userId]);
            $val = $stmt->fetchColumn();
            if (!is_string($val)) {
                return null;
            }
            $trimmed = trim($val);
            return $trimmed !== '' ? $trimmed : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function updateLocale(int $userId, ?string $locale, ?DateTimeImmutable $nowUtc = null): void
    {
        $ts = ($nowUtc ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `locale` = :locale,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':locale'     => $locale,
            ':updated_at' => $ts,
            ':id'         => $userId,
        ]);
    }

    /**
     * Lädt die JSON-kodierten persönlichen UI-Präferenzen eines Benutzers (F-076).
     *
     * @return array<string, mixed>
     */
    public function findUiPreferencesById(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare("SELECT `ui_preferences` FROM `users` WHERE `id` = :id LIMIT 1");
            $stmt->execute([':id' => $userId]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            // Tolerant vor Ausführen von Migration 073
            return [];
        }
    }

    /**
     * Speichert die JSON-kodierten persönlichen UI-Präferenzen eines Benutzers (F-076).
     *
     * @param array<string, mixed> $preferences
     */
    public function updateUiPreferences(int $userId, array $preferences, ?DateTimeImmutable $nowUtc = null): void
    {
        $ts = ($nowUtc ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $encoded = $preferences === []
            ? null
            : json_encode($preferences, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `ui_preferences` = :ui_preferences,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':ui_preferences' => $encoded,
            ':updated_at'     => $ts,
            ':id'             => $userId,
        ]);
    }

    /**
     * Liefert alle aktiven, nicht anonymisierten Benutzer, deren Rolle eine bestimmte Berechtigung
     * besitzt oder die eingebaute System-Administrator-Rolle (`roles.slug === 'admin'`) trägt.
     *
     * @return list<User>
     */
    public function findActiveUsersWithPermission(string $permissionSlug): array
    {
        $slug = trim($permissionSlug);
        if ($slug === '') {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT DISTINCT
                u.*,
                r.`slug` AS `role_slug`,
                r.`name` AS `role_name`,
                r.`base_role`,
                r.`is_system`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            LEFT JOIN `role_permissions` rp ON rp.`role_id` = r.`id`
            LEFT JOIN `permissions` p ON p.`id` = rp.`permission_id`
            WHERE u.`is_active` = 1
              AND (u.`is_anonymized` IS NULL OR u.`is_anonymized` = 0)
              AND (r.`slug` = 'admin' OR p.`slug` = :perm_slug)
            ORDER BY u.`id` ASC
        ");
        $stmt->execute([':perm_slug' => $slug]);

        $users = [];
        $seen = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int) $row['id'];
            if (isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $users[] = $this->hydrate($row);
        }

        return $users;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): User
    {
        $locId = isset($row['location_id']) && $row['location_id'] !== null ? (int) $row['location_id'] : 0;
        if ($locId > 0 && empty($row['location_path'])) {
            try {
                $locRepo = new LocationRepository($this->pdo);
                $paths = $locRepo->resolveFullPathsByIds([$locId]);
                if (isset($paths[$locId])) {
                    $row['location_path'] = $paths[$locId];
                }
            } catch (\Throwable) {
                // Tolerieren falls Minimal-Testschema ohne locations-Tabelle
            }
        }
        return self::hydrateUser($row, $this->utc);
    }
}
