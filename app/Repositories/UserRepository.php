<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final readonly class UserRepository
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
                r.`name` AS `role_name`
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
                r.`name` AS `role_name`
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
                r.`name` AS `role_name`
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
                r.`name` AS `role_name`
            FROM `users` u
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE u.`is_active` = 1
              AND u.`is_anonymized` = 0
              AND r.`slug` IN ('agent', 'teamlead', 'admin')
            ORDER BY u.`first_name` ASC, u.`last_name` ASC
        ");

        $staff = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $staff[] = $this->hydrate($row);
        }

        return $staff;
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

    public function insert(
        int $roleId,
        string $username,
        string $email,
        string $passwordHash,
        string $firstName,
        string $lastName,
        ?string $department,
        ?string $phone,
        DateTimeImmutable $nowUtc
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`,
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

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): User
    {
        return new User(
            id:                  (int) $row['id'],
            roleId:              (int) $row['role_id'],
            role:                UserRole::from((string) $row['role_slug']),
            roleName:            (string) $row['role_name'],
            username:            (string) $row['username'],
            email:               (string) $row['email'],
            passwordHash:        (string) $row['password_hash'],
            firstName:           (string) $row['first_name'],
            lastName:            (string) $row['last_name'],
            department:          isset($row['department']) ? (string) $row['department'] : null,
            phone:               isset($row['phone']) ? (string) $row['phone'] : null,
            isActive:            (bool) $row['is_active'],
            isAnonymized:        (bool) $row['is_anonymized'],
            anonymizedAt:        !empty($row['anonymized_at'])
                ? new DateTimeImmutable((string) $row['anonymized_at'], $this->utc)
                : null,
            failedLoginAttempts: (int) $row['failed_login_attempts'],
            lockedUntil:         !empty($row['locked_until'])
                ? new DateTimeImmutable((string) $row['locked_until'], $this->utc)
                : null,
            lastLoginAt:         !empty($row['last_login_at'])
                ? new DateTimeImmutable((string) $row['last_login_at'], $this->utc)
                : null,
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:           new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }
}
