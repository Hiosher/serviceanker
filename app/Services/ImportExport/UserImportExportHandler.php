<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Repositories\AuditLogRepository;
use App\Repositories\LocationRepository;
use PDO;
use Throwable;

/**
 * Domänen-Handler für Benutzer-Stammdaten und benutzerdefinierte Gruppen (F-135).
 *
 * Sicherheits-Invarianten (`.agents/rules/security_guidelines.md`):
 * - Exportiert NIEMALS `password_hash`, `totp_secret_encrypted`, `totp_recovery_codes_hash`,
 *   `failed_login_attempts` oder `locked_until` und schließt DSGVO-anonymisierte Konten aus.
 * - Verhindert jegliche 4AP-/Privilege-Escalation per Massen-Import: Privilegierte Rollen
 *   (`admin`, `revisor`, `base_role IN ('admin','revisor')` sowie jede Rolle mit mindestens einer
 *   `permissions.requires_dual_control = 1`-Berechtigung) können per Import weder zugewiesen noch
 *   bei bestehenden privilegierten Konten verändert oder deaktiviert werden.
 * - Neue lokale Konten erhalten ein kryptographisch zufälliges Einmal-Passwort + `must_change_password = 1`.
 */
final class UserImportExportHandler implements
    DomainImportExportHandlerInterface,
    DomainImportExportCapabilitiesInterface,
    ActorScopedImportExportHandlerInterface
{
    private int $actorUserId = 0;
    private bool $isSystemAdmin = false;

    /** @var array<string, int>|null */
    private ?array $locationLookupCache = null;

    /** @var array<int, string>|null */
    private ?array $locationPathByIdCache = null;

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    public function setActorContext(int $actorUserId, bool $isSystemAdmin, bool $canViewAllServiceCenters): void
    {
        $this->actorUserId = $actorUserId;
        $this->isSystemAdmin = $isSystemAdmin;
    }

    // =========================================================================
    // 1. METADATEN, FELDSCHEMATA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::USERS;
    }

    public function getSupportedEntities(): array
    {
        return [
            'user'         => 'Benutzer-Stammdaten (ohne Zugangsdaten)',
            'custom_group' => 'Benutzerdefinierte Gruppen & Mitglieder',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        if ($entityType === 'custom_group') {
            return [
                'slug' => [
                    'label'         => 'Gruppen-Slug (z. B. workplace-team)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'name' => [
                    'label'         => 'Anzeigename der Gruppe',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'description' => [
                    'label'         => 'Beschreibung',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'is_active' => [
                    'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'member_emails' => [
                    'label'         => 'Mitglieder (E-Mails, mit Semikolon getrennt)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
            ];
        }

        return [
            'email' => [
                'label'         => 'E-Mail-Adresse (eindeutig)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'username' => [
                'label'         => 'Benutzername (Login-Name)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'first_name' => [
                'label'         => 'Vorname',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'last_name' => [
                'label'         => 'Nachname',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'role_slug' => [
                'label'         => 'Rollen-Slug (nur nicht-privilegierte Rollen, z. B. requester, agent)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'department' => [
                'label'         => 'Abteilung / Bereich',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'phone' => [
                'label'         => 'Telefonnummer',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'location_path' => [
                'label'         => 'Arbeitsplatz-Standort (Standortpfad oder Kürzel, F-126)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'group_slugs' => [
                'label'         => 'Benutzerdefinierte Gruppen (Slugs, mit Semikolon getrennt)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'locale' => [
                'label'         => 'Sprache (de, en)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => ['de', 'en'],
            ],
            'is_active' => [
                'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
        ];
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $clean = trim((string) $value);

        if ($entityType === 'custom_group') {
            if ($matchingKey !== 'slug') {
                return null;
            }
            $stmt = $this->pdo->prepare("SELECT `id` FROM `custom_groups` WHERE `slug` = :val LIMIT 1");
            $stmt->execute([':val' => strtolower($clean)]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        if ($matchingKey === 'email') {
            $stmt = $this->pdo->prepare("SELECT `id` FROM `users` WHERE `email` = :val LIMIT 1");
            $stmt->execute([':val' => $clean]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }
        if ($matchingKey === 'username') {
            $stmt = $this->pdo->prepare("SELECT `id` FROM `users` WHERE `username` = :val LIMIT 1");
            $stmt->execute([':val' => $clean]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (INCL. 4AP- & PRIVILEGE-ESCALATION-SCHUTZ)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        if ($entityType === 'custom_group') {
            return $this->validateCustomGroupRow($data, $matchingKey, $mode);
        }

        return $this->validateUserRow($data, $matchingKey, $mode);
    }

    private function validateUserRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $email = trim((string) ($data['email'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('user', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Benutzer '{$email}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Benutzer '{$email}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        // Bestehenden Benutzer auf Anonymisierung & privilegierte Rolle prüfen
        $existingUser = null;
        if ($existingId !== null) {
            $stmtEx = $this->pdo->prepare("
                SELECT u.`id`, u.`username`, u.`email`, u.`role_id`, u.`is_active`, u.`is_anonymized`,
                       r.`slug` AS `role_slug`, r.`base_role`
                FROM `users` u
                INNER JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE u.`id` = :id
                LIMIT 1
            ");
            $stmtEx->execute([':id' => $existingId]);
            $row = $stmtEx->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $existingUser = $row;
                if ((bool) ($row['is_anonymized'] ?? false)) {
                    $errors[] = 'DSGVO-anonymisierte Benutzerkonten dürfen per Import nicht wiederhergestellt oder verändert werden.';
                }
            }
        }

        // E-Mail & Benutzername validieren
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Ungültige E-Mail-Adresse '{$email}'.";
            } else {
                $ownerByEmail = $this->findExistingIdentifier('user', 'email', $email);
                if ($ownerByEmail !== null && $ownerByEmail !== $existingId) {
                    $errors[] = "E-Mail-Adresse '{$email}' ist bereits einem anderen Benutzer zugeordnet.";
                } else {
                    $normalized['email'] = $email;
                }
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'email' fehlt.";
        }

        if ($username !== '') {
            $ownerByUser = $this->findExistingIdentifier('user', 'username', $username);
            if ($ownerByUser !== null && $ownerByUser !== $existingId) {
                $errors[] = "Benutzername '{$username}' ist bereits vergeben.";
            } else {
                $normalized['username'] = $username;
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'username' fehlt.";
        }

        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        if ($existingId === null) {
            if ($firstName === '') {
                $errors[] = "Pflichtfeld 'first_name' fehlt.";
            }
            if ($lastName === '') {
                $errors[] = "Pflichtfeld 'last_name' fehlt.";
            }
        }
        if ($firstName !== '') {
            $normalized['first_name'] = $firstName;
        }
        if ($lastName !== '') {
            $normalized['last_name'] = $lastName;
        }

        // STRIKTER 4AP- & PRIVILEGE-ESCALATION-SCHUTZ
        $existingIsPrivileged = $existingUser !== null && $this->isRolePrivileged([
            'id'        => (int) $existingUser['role_id'],
            'slug'      => (string) $existingUser['role_slug'],
            'base_role' => (string) ($existingUser['base_role'] ?? $existingUser['role_slug']),
        ]);

        $rawRoleSlug = strtolower(trim((string) ($data['role_slug'] ?? '')));
        if ($rawRoleSlug !== '') {
            $targetRole = $this->findRoleRowBySlug($rawRoleSlug);
            if ($targetRole === null) {
                $errors[] = "Rolle '{$rawRoleSlug}' wurde nicht gefunden.";
            } else {
                $targetIsPrivileged = $this->isRolePrivileged($targetRole);
                $isUnchangedExistingRole = $existingUser !== null && (int) $existingUser['role_id'] === (int) $targetRole['id'];

                if ($targetIsPrivileged && !$isUnchangedExistingRole) {
                    $errors[] = "Sicherheitsblockade (4AP): Privilegierte Rolle '{$rawRoleSlug}' darf nicht per Massen-Import zugewiesen werden.";
                } elseif ($existingIsPrivileged && !$isUnchangedExistingRole) {
                    $errors[] = "Sicherheitsblockade (4AP): Die Rolle eines privilegierten Benutzers darf nicht per Massen-Import geändert werden.";
                } elseif (!$isUnchangedExistingRole) {
                    $normalized['role_id'] = (int) $targetRole['id'];
                }
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'role_slug' fehlt.";
        }

        // Aktiv-Status (Selbst-Aussperrung & Deaktivierung privilegierter Konten blockieren)
        if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
            $isActive = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            if ($isActive === 0 && $existingId !== null) {
                if ($this->actorUserId > 0 && $existingId === $this->actorUserId) {
                    $errors[] = 'Du kannst dein eigenes Benutzerkonto nicht per Import deaktivieren.';
                } elseif ($existingIsPrivileged) {
                    $errors[] = 'Sicherheitsblockade: Privilegierte Benutzerkonten (Admin/Revisor/4AP) dürfen nicht per Massen-Import deaktiviert werden.';
                }
            }
            $normalized['is_active'] = $isActive;
        } elseif ($existingId === null) {
            $normalized['is_active'] = 1;
        }

        if (array_key_exists('department', $data)) {
            $dept = trim((string) ($data['department'] ?? ''));
            $normalized['department'] = $dept !== '' ? $dept : null;
        } elseif ($existingId === null) {
            $normalized['department'] = null;
        }

        if (array_key_exists('phone', $data)) {
            $phone = trim((string) ($data['phone'] ?? ''));
            $normalized['phone'] = $phone !== '' ? $phone : null;
        } elseif ($existingId === null) {
            $normalized['phone'] = null;
        }

        if (array_key_exists('locale', $data)) {
            $loc = strtolower(trim((string) ($data['locale'] ?? '')));
            if ($loc === '') {
                $normalized['locale'] = null;
            } elseif (!in_array($loc, ['de', 'en'], true)) {
                $errors[] = "Ungültige Sprache '{$loc}'. Erlaubt: de, en.";
            } else {
                $normalized['locale'] = $loc;
            }
        } elseif ($existingId === null) {
            $normalized['locale'] = null;
        }

        // Inline-Referenz: Hierarchischer Standort (`location_path`, F-126)
        if (array_key_exists('location_path', $data)) {
            $locRef = trim((string) ($data['location_path'] ?? ''));
            if ($locRef === '') {
                $normalized['location_id'] = null;
            } else {
                $locId = $this->resolveLocationId($locRef);
                if ($locId === null) {
                    $errors[] = "Standort '{$locRef}' wurde nicht in der Standort-Hierarchie gefunden.";
                } else {
                    $normalized['location_id'] = $locId;
                }
            }
        } elseif ($existingId === null) {
            $normalized['location_id'] = null;
        }

        // Inline-Referenz: Benutzerdefinierte Gruppen (`group_slugs`)
        if (array_key_exists('group_slugs', $data)) {
            $rawGroups = trim((string) ($data['group_slugs'] ?? ''));
            if ($rawGroups === '') {
                $normalized['_group_ids'] = [];
            } else {
                $groupIds = [];
                foreach ($this->splitMultiValue($rawGroups) as $gSlug) {
                    $gid = $this->findExistingIdentifier('custom_group', 'slug', $gSlug);
                    if ($gid === null) {
                        $errors[] = "Benutzerdefinierte Gruppe '{$gSlug}' wurde nicht gefunden.";
                    } else {
                        $groupIds[$gid] = $gid;
                    }
                }
                $normalized['_group_ids'] = array_values($groupIds);
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    private function validateCustomGroupRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('custom_group', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Gruppe '{$slug}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Gruppe '{$slug}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        if ($existingId === null) {
            if ($slug === '') {
                $errors[] = "Pflichtfeld 'slug' fehlt.";
            } elseif (!preg_match('/^[a-z0-9_-]{2,50}$/', $slug)) {
                $errors[] = "Ungültiges Gruppen-Slug-Format '{$slug}' (erlaubt: 2–50 Zeichen a-z, 0-9, _, -).";
            }
            if ($name === '') {
                $errors[] = "Pflichtfeld 'name' fehlt.";
            }
        }
        if ($slug !== '') {
            $normalized['slug'] = $slug;
        }
        if ($name !== '') {
            $normalized['name'] = $name;
        }

        if (array_key_exists('description', $data)) {
            $desc = trim((string) ($data['description'] ?? ''));
            $normalized['description'] = $desc !== '' ? $desc : null;
        } elseif ($existingId === null) {
            $normalized['description'] = null;
        }

        if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
            $normalized['is_active'] = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        } elseif ($existingId === null) {
            $normalized['is_active'] = 1;
        }

        // Inline-Referenz: Gruppenmitglieder (`member_emails`)
        if (array_key_exists('member_emails', $data)) {
            $rawMembers = trim((string) ($data['member_emails'] ?? ''));
            if ($rawMembers === '') {
                $normalized['_member_user_ids'] = [];
            } else {
                $memberIds = [];
                foreach ($this->splitMultiValue($rawMembers) as $email) {
                    $uid = $this->findExistingIdentifier('user', 'email', $email);
                    if ($uid === null) {
                        $errors[] = "Gruppenmitglied mit E-Mail '{$email}' wurde nicht gefunden.";
                    } else {
                        $memberIds[$uid] = $uid;
                    }
                }
                $normalized['_member_user_ids'] = array_values($memberIds);
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    // =========================================================================
    // 3. PERSISTENZ (INSERT / UPDATE) & MITGLIEDER-SYNC
    // =========================================================================

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($entityType === 'custom_group') {
            $stmt = $this->pdo->prepare("
                INSERT INTO `custom_groups` (`slug`, `name`, `description`, `is_active`, `created_at`, `updated_at`)
                VALUES (:slug, :name, :description, :is_active, :created_at, :updated_at)
            ");
            $stmt->execute([
                ':slug'        => (string) $data['slug'],
                ':name'        => (string) $data['name'],
                ':description' => $data['description'] ?? null,
                ':is_active'   => (int) ($data['is_active'] ?? 1),
                ':created_at'  => $nowStr,
                ':updated_at'  => $nowStr,
            ]);
            $newId = (int) $this->pdo->lastInsertId();

            if (array_key_exists('_member_user_ids', $data) && is_array($data['_member_user_ids'])) {
                $this->syncGroupMembers($newId, $data['_member_user_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'custom_group', $newId, 'imported_insert', null, $auditNew),
                $now
            );
            return $newId;
        }

        // user: kryptographisch zufälliges Initial-Passwort + Pflichtwechsel beim ersten Login
        $initialHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        $stmt = $this->pdo->prepare("
            INSERT INTO `users` (
                `role_id`, `auth_source`, `username`, `email`, `password_hash`,
                `must_change_password`, `first_name`, `last_name`, `department`,
                `location_id`, `phone`, `locale`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :role_id, 'local', :username, :email, :password_hash,
                1, :first_name, :last_name, :department,
                :location_id, :phone, :locale, :is_active, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':role_id'       => (int) $data['role_id'],
            ':username'      => (string) $data['username'],
            ':email'         => (string) $data['email'],
            ':password_hash' => $initialHash,
            ':first_name'    => (string) $data['first_name'],
            ':last_name'     => (string) $data['last_name'],
            ':department'    => $data['department'] ?? null,
            ':location_id'   => $data['location_id'] ?? null,
            ':phone'         => $data['phone'] ?? null,
            ':locale'        => $data['locale'] ?? null,
            ':is_active'     => (int) ($data['is_active'] ?? 1),
            ':created_at'    => $nowStr,
            ':updated_at'    => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        if (array_key_exists('_group_ids', $data) && is_array($data['_group_ids'])) {
            $this->syncUserGroups($newId, $data['_group_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'user', $newId, 'imported_insert', null, $auditNew),
            $now
        );
        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($entityType === 'custom_group') {
            $stmtOld = $this->pdo->prepare("SELECT * FROM `custom_groups` WHERE `id` = :id LIMIT 1");
            $stmtOld->execute([':id' => $id]);
            $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

            $fields = [];
            $params = [':id' => $id];
            foreach (['slug', 'name', 'description', 'is_active'] as $col) {
                if (array_key_exists($col, $data)) {
                    $fields[] = "`{$col}` = :{$col}";
                    $params[':' . $col] = $data[$col];
                }
            }
            $fields[] = "`updated_at` = :updated_at";
            $params[':updated_at'] = $nowStr;

            $stmt = $this->pdo->prepare("UPDATE `custom_groups` SET " . implode(', ', $fields) . " WHERE `id` = :id");
            $stmt->execute($params);

            if (array_key_exists('_member_user_ids', $data) && is_array($data['_member_user_ids'])) {
                $this->syncGroupMembers($id, $data['_member_user_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'custom_group', $id, 'imported_update', $oldRow ?: null, $auditNew),
                $now
            );
            return;
        }

        // user: niemals password_hash / MFA / Secrets im Audit-Snapshot oder Update anfassen
        $stmtOld = $this->pdo->prepare("
            SELECT `id`, `role_id`, `username`, `email`, `first_name`, `last_name`,
                   `department`, `location_id`, `phone`, `locale`, `is_active`
            FROM `users`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];
        foreach (['role_id', 'username', 'email', 'first_name', 'last_name', 'department', 'location_id', 'phone', 'locale', 'is_active'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $stmt = $this->pdo->prepare("UPDATE `users` SET " . implode(', ', $fields) . " WHERE `id` = :id");
        $stmt->execute($params);

        if (array_key_exists('_group_ids', $data) && is_array($data['_group_ids'])) {
            $this->syncUserGroups($id, $data['_group_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'user', $id, 'imported_update', $oldRow ?: null, $auditNew),
            $now
        );
    }

    // =========================================================================
    // 4. DATENEXPORT (STRIKT OHNE CREDENTIALS / SECRETS)
    // =========================================================================

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $params = [];

        if ($entityType === 'custom_group') {
            $sql = "
                SELECT g.id, g.slug, g.name, g.description, g.is_active, g.created_at, g.updated_at
                FROM `custom_groups` g
                WHERE 1=1
            ";
            if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
                $sql .= " AND g.is_active = :is_active";
                $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
            if (!empty($filters['search'])) {
                $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND (g.slug LIKE :q1 ESCAPE '!' OR g.name LIKE :q2 ESCAPE '!')";
                $params[':q1'] = $needle;
                $params[':q2'] = $needle;
            }
            $sql .= " ORDER BY g.slug ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $membersByGroup = $this->fetchMemberEmailsByGroupId();
            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $gid = (int) $row['id'];
                unset($row['id']);
                $row['member_emails'] = isset($membersByGroup[$gid]) ? implode('; ', $membersByGroup[$gid]) : '';
                $rows[] = $row;
            }
            return $rows;
        }

        // user: strikt explizite Spalten-Allowlist (niemals password_hash, totp_*, locked_until)
        $sql = "
            SELECT u.id, u.email, u.username, u.first_name, u.last_name,
                   r.slug AS role_slug, u.department, u.phone, u.location_id,
                   u.locale, u.auth_source, u.is_active, u.created_at, u.updated_at
            FROM `users` u
            INNER JOIN `roles` r ON r.id = u.role_id
            WHERE u.is_anonymized = 0
        ";
        if (!empty($filters['role_slug'])) {
            $sql .= " AND r.slug = :role_slug";
            $params[':role_slug'] = trim((string) $filters['role_slug']);
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $sql .= " AND u.is_active = :is_active";
            $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (!empty($filters['auth_source'])) {
            $sql .= " AND u.auth_source = :auth_source";
            $params[':auth_source'] = trim((string) $filters['auth_source']);
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (u.email LIKE :q1 ESCAPE '!' OR u.username LIKE :q2 ESCAPE '!' OR u.first_name LIKE :q3 ESCAPE '!' OR u.last_name LIKE :q4 ESCAPE '!' OR u.department LIKE :q5 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
            $params[':q4'] = $needle;
            $params[':q5'] = $needle;
        }
        $sql .= " ORDER BY u.last_name ASC, u.first_name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $groupsByUser = $this->fetchGroupSlugsByUserId();
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int) $row['id'];
            $locId = isset($row['location_id']) && $row['location_id'] !== null ? (int) $row['location_id'] : null;
            // Defense-in-Depth: strikte Output-Allowlist (niemals password_hash, totp_*, locked_until)
            $rows[] = [
                'email'         => (string) ($row['email'] ?? ''),
                'username'      => (string) ($row['username'] ?? ''),
                'first_name'    => (string) ($row['first_name'] ?? ''),
                'last_name'     => (string) ($row['last_name'] ?? ''),
                'role_slug'     => (string) ($row['role_slug'] ?? ''),
                'department'    => (string) ($row['department'] ?? ''),
                'phone'         => (string) ($row['phone'] ?? ''),
                'location_path' => $locId !== null ? ($this->getLocationPathById($locId) ?? '') : '',
                'group_slugs'   => isset($groupsByUser[$uid]) ? implode('; ', $groupsByUser[$uid]) : '',
                'locale'        => (string) ($row['locale'] ?? ''),
                'auth_source'   => (string) ($row['auth_source'] ?? 'local'),
                'is_active'     => (int) ($row['is_active'] ?? 1),
                'created_at'    => (string) ($row['created_at'] ?? ''),
                'updated_at'    => (string) ($row['updated_at'] ?? ''),
            ];
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        if ($entityType === 'custom_group') {
            return [
                'is_active' => [
                    'label'   => 'Aktiv-Status',
                    'type'    => 'select',
                    'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Slug oder Name)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. workplace',
                ],
            ];
        }

        $roleOptions = [];
        try {
            $stmt = $this->pdo->query("SELECT `slug`, `name` FROM `roles` ORDER BY `name` ASC");
            if ($stmt !== false) {
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $roleOptions[(string) $r['slug']] = (string) $r['name'] . ' (' . (string) $r['slug'] . ')';
                }
            }
        } catch (Throwable) {
        }

        return [
            'role_slug' => [
                'label'   => 'Rolle',
                'type'    => 'select',
                'options' => $roleOptions,
            ],
            'is_active' => [
                'label'   => 'Aktiv-Status',
                'type'    => 'select',
                'options' => ['1' => 'Aktiv', '0' => 'Deaktiviert'],
            ],
            'auth_source' => [
                'label'   => 'Benutzerquelle',
                'type'    => 'select',
                'options' => ['local' => 'Lokal', 'ldap' => 'LDAP', 'oidc' => 'OIDC', 'scim' => 'SCIM'],
            ],
            'search' => [
                'label'       => 'Suchbegriff (Name, E-Mail, Benutzername, Abteilung)',
                'type'        => 'text',
                'placeholder' => 'z. B. @firma.de oder Finanzen',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        if ($entityType === 'custom_group') {
            return [
                [
                    'slug'          => 'workplace-team',
                    'name'          => 'Workplace & Clients',
                    'description'   => 'Betreuung von Endgeräten und Arbeitsplätzen',
                    'is_active'     => '1',
                    'member_emails' => 'agent@serviceanker.local',
                ],
            ];
        }

        return [
            [
                'email'         => 'max.muster@firma.local',
                'username'      => 'mmuster',
                'first_name'    => 'Max',
                'last_name'     => 'Mustermann',
                'role_slug'     => 'requester',
                'department'    => 'Finanzen',
                'phone'         => '+49 30 123456',
                'location_path' => '',
                'group_slugs'   => '',
                'locale'        => 'de',
                'is_active'     => '1',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        if ($entityType === 'custom_group') {
            return [
                'slug'          => ['kuerzel', 'key', 'group_slug', 'id'],
                'name'          => ['bezeichnung', 'gruppenname', 'group_name', 'titel'],
                'description'   => ['beschreibung', 'details'],
                'is_active'     => ['aktiv', 'active', 'status'],
                'member_emails' => ['mitglieder', 'members', 'users', 'benutzer'],
            ];
        }

        return [
            'email'         => ['e_mail', 'mail', 'email_adresse'],
            'username'      => ['benutzername', 'login', 'account', 'samaccountname', 'uid'],
            'first_name'    => ['vorname', 'given_name', 'firstname'],
            'last_name'     => ['nachname', 'familienname', 'surname', 'lastname'],
            'role_slug'     => ['rolle', 'role', 'rollen_slug'],
            'department'    => ['abteilung', 'bereich', 'fachbereich', 'org_unit'],
            'phone'         => ['telefon', 'telefonnummer', 'tel', 'telephone'],
            'location_path' => ['standort', 'standortpfad', 'location', 'raum'],
            'group_slugs'   => ['gruppen', 'groups', 'teams'],
            'locale'        => ['sprache', 'language', 'lang'],
            'is_active'     => ['aktiv', 'active', 'status'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return $entityType === 'custom_group' ? 'slug' : 'email';
    }

    // =========================================================================
    // 5. INTERNE HELFER (DYNAMISCHE 4AP-PRÜFUNG, STANDORT & GRUPPEN-SYNC)
    // =========================================================================

    /**
     * @return array<string, mixed>|null
     */
    private function findRoleRowBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare("SELECT `id`, `slug`, `base_role` FROM `roles` WHERE `slug` = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Spiegelt `RoleService::isRolePrivileged()` dynamisch gegen die DB (fail-closed!).
     *
     * @param array<string, mixed> $roleRow
     */
    private function isRolePrivileged(array $roleRow): bool
    {
        $slug = strtolower(trim((string) ($roleRow['slug'] ?? '')));
        $baseRole = strtolower(trim((string) ($roleRow['base_role'] ?? $slug)));

        if (in_array($slug, ['admin', 'revisor'], true) || in_array($baseRole, ['admin', 'revisor'], true)) {
            return true;
        }

        $roleId = (int) ($roleRow['id'] ?? 0);
        if ($roleId <= 0) {
            return true; // Fail-Closed
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `role_permissions` rp
                INNER JOIN `permissions` p ON p.`id` = rp.`permission_id`
                WHERE rp.`role_id` = :rid AND p.`requires_dual_control` = 1
            ");
            $stmt->execute([':rid' => $roleId]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            // Fail-Closed: Falls Dual-Control-Prüfung scheitert, Rolle als privilegiert einstufen
            return true;
        }
    }

    private function loadLocationCaches(): void
    {
        if ($this->locationLookupCache !== null) {
            return;
        }
        $this->locationLookupCache = [];
        $this->locationPathByIdCache = [];
        try {
            $repo = new LocationRepository($this->pdo);
            foreach ($repo->findAllTree(false, false) as $loc) {
                $this->locationPathByIdCache[$loc->id] = $loc->fullPath;
                $normPath = self::normalizeLocationPathKey($loc->fullPath);
                if ($normPath !== '') {
                    $this->locationLookupCache['path:' . $normPath] = $loc->id;
                }
                if ($loc->code !== null && trim($loc->code) !== '') {
                    $this->locationLookupCache['code:' . self::asciiLower(trim($loc->code))] = $loc->id;
                }
            }
        } catch (Throwable) {
        }
    }

    private function resolveLocationId(string $ref): ?int
    {
        $this->loadLocationCaches();
        $codeKey = 'code:' . self::asciiLower(trim($ref));
        if (isset($this->locationLookupCache[$codeKey])) {
            return $this->locationLookupCache[$codeKey];
        }
        $pathKey = 'path:' . self::normalizeLocationPathKey($ref);
        return $this->locationLookupCache[$pathKey] ?? null;
    }

    private function getLocationPathById(int $locationId): ?string
    {
        $this->loadLocationCaches();
        return $this->locationPathByIdCache[$locationId] ?? null;
    }

    /**
     * @param list<int> $groupIds
     */
    private function syncUserGroups(int $userId, array $groupIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `custom_group_members` WHERE `user_id` = :uid");
        $del->execute([':uid' => $userId]);

        if ($groupIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `custom_group_members` (`group_id`, `user_id`, `assigned_at`)
            VALUES (:gid, :uid, :assigned_at)
        ");
        foreach (array_unique($groupIds) as $gid) {
            $ins->execute([':gid' => (int) $gid, ':uid' => $userId, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * @param list<int> $memberIds
     */
    private function syncGroupMembers(int $groupId, array $memberIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `custom_group_members` WHERE `group_id` = :gid");
        $del->execute([':gid' => $groupId]);

        if ($memberIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `custom_group_members` (`group_id`, `user_id`, `assigned_at`)
            VALUES (:gid, :uid, :assigned_at)
        ");
        foreach (array_unique($memberIds) as $uid) {
            $ins->execute([':gid' => $groupId, ':uid' => (int) $uid, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchGroupSlugsByUserId(): array
    {
        $map = [];
        try {
            $stmt = $this->pdo->query("
                SELECT cgm.user_id, cg.slug
                FROM `custom_group_members` cgm
                INNER JOIN `custom_groups` cg ON cg.id = cgm.group_id
                ORDER BY cg.slug ASC
            ");
            if ($stmt !== false) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $map[(int) $row['user_id']][] = (string) $row['slug'];
                }
            }
        } catch (Throwable) {
        }
        return $map;
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchMemberEmailsByGroupId(): array
    {
        $map = [];
        try {
            $stmt = $this->pdo->query("
                SELECT cgm.group_id, u.email
                FROM `custom_group_members` cgm
                INNER JOIN `users` u ON u.id = cgm.user_id
                WHERE u.is_anonymized = 0
                ORDER BY u.email ASC
            ");
            if ($stmt !== false) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $map[(int) $row['group_id']][] = (string) $row['email'];
                }
            }
        } catch (Throwable) {
        }
        return $map;
    }

    /**
     * @return list<string>
     */
    private function splitMultiValue(string $raw): array
    {
        $parts = preg_split('/[;,]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return array_values(array_unique($out));
    }

    private static function normalizeLocationPathKey(string $raw): string
    {
        $parts = preg_split('/\s*(?:›|>|\/)\s*/u', trim($raw)) ?: [];
        $clean = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $clean[] = self::asciiLower($t);
            }
        }
        return implode('>', $clean);
    }

    private static function asciiLower(string $value): string
    {
        $lower = strtr($value, ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']);
        return function_exists('mb_strtolower') ? mb_strtolower($lower, 'UTF-8') : strtolower($lower);
    }
}
