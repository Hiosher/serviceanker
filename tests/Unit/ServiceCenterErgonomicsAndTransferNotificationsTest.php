<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCustomGroupDto;
use App\DTOs\SaveMailCenterProfileDto;
use App\Enums\Impact;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\TransferNotificationMode;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\TicketTransferredEvent;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Models\MailCenterProfile;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\MailSettingsRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CustomGroupService;
use App\Services\MailAdministrationService;
use App\Services\NotificationPreferenceService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F080FakeStatement')) {
    final class F080FakeStatement extends PDOStatement
    {
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         * @param ?callable $onExecute
         */
        public function __construct(
            private array $rows = [],
            private mixed $onExecute = null,
        ) {}

        public function execute(?array $params = null): bool
        {
            $this->cursor = 0;
            if (is_callable($this->onExecute)) {
                $result = ($this->onExecute)($params ?? []);
                if (is_array($result)) {
                    $this->rows = $result;
                }
            }
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                $col = [];
                foreach ($this->rows as $row) {
                    $col[] = reset($row);
                }
                return $col;
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }
    }
}

if (!class_exists('Tests\Unit\F080FakePdo')) {
    final class F080FakePdo extends PDO
    {
        public bool $inTx = false;
        /** @var list<array{sql: string, params: array<string, mixed>}> */
        public array $executed = [];
        /** @var callable */
        private mixed $responder;

        public function __construct(?callable $responder = null)
        {
            $this->responder = $responder ?? static fn(string $sql, array $params): array => [];
        }

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return '1'; }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $this->executed[] = ['sql' => $query, 'params' => []];
            $rows = ($this->responder)($query, []);
            return new F080FakeStatement(is_array($rows) ? $rows : []);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new F080FakeStatement([], function (array $params) use ($query): array {
                $this->executed[] = ['sql' => $query, 'params' => $params];
                $rows = ($this->responder)($query, $params);
                return is_array($rows) ? $rows : [];
            });
        }
    }
}

final class ServiceCenterErgonomicsAndTransferNotificationsTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-13 10:00:00', new DateTimeZone('UTC'));
    }

    public function runAll(): void
    {
        $this->testTransferNotificationModeEnumTranslations();
        $this->testCustomGroupFindAllBatchLoadsMembers();
        $this->testCustomGroupUpdateCanClearAllMembers();
        $this->testServiceCenterDirectVsEffectiveAssignedUserIds();
        $this->testMailCenterProfileRepositoryPersistenceAndHydration();
        $this->testMailAdministrationServiceValidationAndPersistence();
        $this->testQueueNotificationMailListenerTransferModes();
        $this->testMigrationsAndViewInvariants();

        echo "[OK] ServiceCenterErgonomicsAndTransferNotificationsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion fehlgeschlagen ({$message}): erwartet " . var_export($expected, true) . ', erhalten ' . var_export($actual, true)
            );
        }
        $this->assertions++;
    }

    private function createClock(): ClockInterface
    {
        $fixed = $this->now;
        return new class($fixed) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    /**
     * @param list<RecordAuditLogDto> $recorded
     */
    private function createAuditLogger(array &$recorded): AuditLoggerService
    {
        $repo = new class($recorded) extends AuditLogRepository {
            /** @var list<RecordAuditLogDto> */
            public array $logRef;
            public function __construct(array &$recorded)
            {
                $this->logRef = &$recorded;
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int
            {
                $this->logRef[] = $dto;
                return count($this->logRef);
            }
        };

        return new AuditLoggerService($repo, $this->createClock());
    }

    private function testTransferNotificationModeEnumTranslations(): void
    {
        foreach (TransferNotificationMode::cases() as $mode) {
            $deLabel = $mode->label('de');
            $enLabel = $mode->label('en');
            $deDesc  = $mode->description('de');
            $enDesc  = $mode->description('en');

            $this->assert($deLabel !== '' && !str_starts_with($deLabel, 'enums.'), "DE label für {$mode->value}");
            $this->assert($enLabel !== '' && !str_starts_with($enLabel, 'enums.'), "EN label für {$mode->value}");
            $this->assert($deDesc !== '' && !str_starts_with($deDesc, 'enums.'), "DE description für {$mode->value}");
            $this->assert($enDesc !== '' && !str_starts_with($enDesc, 'enums.'), "EN description für {$mode->value}");
            $this->assert(str_starts_with($mode->badgeClass(), 'badge-'), "Badge-Klasse für {$mode->value}");
        }
    }

    private function testCustomGroupFindAllBatchLoadsMembers(): void
    {
        $nowStr = $this->now->format('Y-m-d H:i:s');
        $pdo = new F080FakePdo(static function (string $sql) use ($nowStr): array {
            if (str_contains($sql, 'FROM `custom_groups`')) {
                return [
                    [
                        'id'           => 1,
                        'slug'         => 'network-team',
                        'name'         => 'Netzwerk-Team',
                        'description'  => 'Netzwerk & Firewall',
                        'is_active'    => 1,
                        'created_at'   => $nowStr,
                        'updated_at'   => $nowStr,
                        'member_count' => 3,
                    ],
                    [
                        'id'           => 2,
                        'slug'         => 'empty-team',
                        'name'         => 'Leere Gruppe',
                        'description'  => null,
                        'is_active'    => 1,
                        'created_at'   => $nowStr,
                        'updated_at'   => $nowStr,
                        'member_count' => 0,
                    ],
                ];
            }
            if (str_contains($sql, 'FROM `custom_group_members`')) {
                return [
                    ['group_id' => 1, 'user_id' => 10],
                    ['group_id' => 1, 'user_id' => 20],
                    ['group_id' => 1, 'user_id' => 30],
                ];
            }
            return [];
        });

        $repo = new CustomGroupRepository($pdo);
        $groups = $repo->findAll();

        $this->assertSame(2, count($groups), 'findAll() liefert beide Gruppen');
        $this->assertSame([10, 20, 30], $groups[0]->memberUserIds, 'findAll() hydriert memberUserIds per Batch-Query');
        $this->assertSame([], $groups[1]->memberUserIds, 'Leere Gruppe erhält leeres memberUserIds-Array');
        $this->assertSame(2, count($pdo->executed), 'Exakt 2 Queries (kein N+1)');
    }

    private function testCustomGroupUpdateCanClearAllMembers(): void
    {
        $pdo = new F080FakePdo();
        $now = $this->now;
        $state = [
            'group' => new CustomGroup(1, 'network-team', 'Netzwerk-Team', 'Alt', true, $now, $now, 3, [10, 20, 30]),
            'syncCalls' => [],
        ];

        $repo = new class($pdo, $state, $now) extends CustomGroupRepository {
            public function __construct(PDO $pdo, public array &$state, private DateTimeImmutable $now)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?CustomGroup { return $this->state['group']; }
            public function findBySlug(string $slug): ?CustomGroup { return $this->state['group']; }
            public function update(SaveCustomGroupDto $dto, DateTimeImmutable $nowUtc): void
            {
                $g = $this->state['group'];
                $this->state['group'] = new CustomGroup(
                    $g->id,
                    $dto->slug,
                    $dto->name,
                    $dto->description,
                    $dto->isActive,
                    $g->createdAt,
                    $nowUtc,
                    count($g->memberUserIds),
                    $g->memberUserIds,
                );
            }
            public function syncMembers(int $groupId, array $userIds): void
            {
                $this->state['syncCalls'][] = [$groupId, $userIds];
                $g = $this->state['group'];
                $clean = array_values(array_unique(array_map('intval', $userIds)));
                $this->state['group'] = new CustomGroup(
                    $g->id,
                    $g->slug,
                    $g->name,
                    $g->description,
                    $g->isActive,
                    $g->createdAt,
                    $this->now,
                    count($clean),
                    $clean,
                );
            }
        };

        $auditLogs = [];
        $service = new CustomGroupService($pdo, $repo, $this->createAuditLogger($auditLogs), $this->createClock());

        // Leeres memberUserIds[] muss syncMembers() aufrufen und die Gruppe komplett leeren (Bugfix F-080)
        $updated = $service->updateGroup(new SaveCustomGroupDto(
            id:            1,
            name:          'Netzwerk-Team',
            slug:          'network-team',
            description:   'Geleert',
            isActive:      true,
            memberUserIds: [],
        ), actorUserId: 2);

        $this->assertSame(1, count($state['syncCalls']), 'syncMembers() wurde auch bei leerem memberUserIds[] aufgerufen');
        $this->assertSame([], $updated->memberUserIds, 'Mitgliederliste nach Update vollständig leer');
        $this->assertSame(0, $updated->memberCount, 'memberCount nach Update ist 0');
        $this->assertSame([10, 20, 30], $auditLogs[0]->oldValues['member_user_ids'] ?? null, 'Audit-Log dokumentiert alte Mitglieder');
        $this->assertSame([], $auditLogs[0]->newValues['member_user_ids'] ?? null, 'Audit-Log dokumentiert neue leere Liste');
    }

    private function testServiceCenterDirectVsEffectiveAssignedUserIds(): void
    {
        $pdo = new F080FakePdo(static function (string $sql): array {
            if (str_contains($sql, 'FROM `service_center_users`')) {
                return [
                    ['user_id' => 101],
                    ['user_id' => 102],
                ];
            }
            if (str_contains($sql, 'FROM `service_center_groups`')) {
                return [
                    ['user_id' => 102],
                    ['user_id' => 103],
                ];
            }
            return [];
        });

        $repo = new ServiceCenterRepository($pdo);
        $directIds = $repo->findDirectAssignedUserIds(1);
        $effectiveIds = $repo->findAssignedUserIds(1);

        $this->assertSame([101, 102], $directIds, 'findDirectAssignedUserIds() liefert nur direkte Zuweisungen (ohne User 103 aus Gruppe)');
        $this->assertSame([101, 102, 103], $effectiveIds, 'findAssignedUserIds() liefert alle effektiven Bearbeiter inkl. Gruppe');
    }

    private function testMailCenterProfileRepositoryPersistenceAndHydration(): void
    {
        $nowStr = $this->now->format('Y-m-d H:i:s');
        $storedRow = null;

        $pdo = new F080FakePdo(static function (string $sql, array $params) use (&$storedRow, $nowStr): array {
            if (str_contains($sql, 'SELECT COUNT(*) FROM `mail_center_profiles`')) {
                return [[$storedRow === null ? 0 : 1]];
            }
            if (str_contains($sql, 'INSERT INTO `mail_center_profiles`') || str_contains($sql, 'UPDATE `mail_center_profiles`')) {
                $storedRow = [
                    'id'                          => 7,
                    'service_center_id'           => $params[':service_center_id'],
                    'inbound_account_id'          => $params[':inbound_account_id'],
                    'outbound_account_id'         => $params[':outbound_account_id'],
                    'sender_display_name'         => $params[':sender_display_name'],
                    'email_signature_html'        => $params[':email_signature_html'],
                    'email_signature_text'        => $params[':email_signature_text'],
                    'auto_reply_enabled'          => $params[':auto_reply_enabled'],
                    'auto_reply_subject_template' => $params[':auto_reply_subject_template'],
                    'auto_reply_body_template'    => $params[':auto_reply_body_template'],
                    'transfer_notification_mode'  => $params[':transfer_notification_mode'],
                    'transfer_notification_email' => $params[':transfer_notification_email'],
                    'created_at'                  => $nowStr,
                    'updated_at'                  => $nowStr,
                    'service_center_name'         => 'Personalwesen',
                ];
                return [];
            }
            if (str_contains($sql, 'FROM `mail_center_profiles`')) {
                return $storedRow !== null ? [$storedRow] : [];
            }
            return [];
        });

        $repo = new MailCenterProfileRepository($pdo);
        $saved = $repo->save(new SaveMailCenterProfileDto(
            serviceCenterId:           2,
            transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
            transferNotificationEmail: 'hr-team@example.com',
        ), $this->now);

        $this->assertSame(TransferNotificationMode::DISTRIBUTION_EMAIL, $saved->transferNotificationMode, 'Repository speichert & hydriert distribution_email');
        $this->assertSame('hr-team@example.com', $saved->transferNotificationEmail, 'Repository speichert & hydriert Verteiler-E-Mail');
        $this->assertSame('distribution_email', $saved->toArray()['transfer_notification_mode'], 'toArray() enthält transfer_notification_mode');

        $updated = $repo->save(new SaveMailCenterProfileDto(
            serviceCenterId:           2,
            transferNotificationMode:  TransferNotificationMode::DISABLED,
            transferNotificationEmail: null,
        ), $this->now);

        $this->assertSame(TransferNotificationMode::DISABLED, $updated->transferNotificationMode, 'Repository aktualisiert Modus auf disabled');
        $this->assertSame(null, $updated->transferNotificationEmail, 'Repository leert transfer_notification_email');
    }

    private function testMailAdministrationServiceValidationAndPersistence(): void
    {
        $pdo = new F080FakePdo();
        $now = $this->now;
        $savedProfile = null;

        $profileRepo = new class($pdo, $savedProfile, $now) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, public ?MailCenterProfile &$savedRef, private DateTimeImmutable $now)
            {
                parent::__construct($pdo);
            }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile { return $this->savedRef; }
            public function save(SaveMailCenterProfileDto $dto, DateTimeImmutable $nowUtc): MailCenterProfile
            {
                $this->savedRef = new MailCenterProfile(
                    id:                        1,
                    serviceCenterId:           $dto->serviceCenterId,
                    inboundAccountId:          $dto->inboundAccountId,
                    outboundAccountId:         $dto->outboundAccountId,
                    senderDisplayName:         $dto->senderDisplayName,
                    emailSignatureHtml:        $dto->emailSignatureHtml,
                    emailSignatureText:        $dto->emailSignatureText,
                    autoReplyEnabled:          $dto->autoReplyEnabled,
                    autoReplySubjectTemplate:  $dto->autoReplySubjectTemplate,
                    autoReplyBodyTemplate:     $dto->autoReplyBodyTemplate,
                    createdAt:                 $this->now,
                    updatedAt:                 $nowUtc,
                    transferNotificationMode:  $dto->transferNotificationMode,
                    transferNotificationEmail: $dto->transferNotificationEmail,
                );
                return $this->savedRef;
            }
        };

        $scRepo = new class($pdo, $now) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter
            {
                return new ServiceCenter($id, 'hr', 'HR', 'Personalwesen', null, null, null, false, true, $this->now, $this->now);
            }
        };

        $auditLogs = [];
        $service = new MailAdministrationService(
            profileRepository:       $profileRepo,
            settingsRepository:      new MailSettingsRepository($pdo),
            mailAccountRepository:   new MailAccountRepository($pdo),
            serviceCenterRepository: $scRepo,
            auditLogger:             $this->createAuditLogger($auditLogs),
            clock:                   $this->createClock(),
            pdo:                     $pdo,
        );

        // 1. DISTRIBUTION_EMAIL ohne Adresse schlägt fehl
        $threwEmpty = false;
        try {
            $service->saveCenterProfile(new SaveMailCenterProfileDto(
                serviceCenterId:           1,
                transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
                transferNotificationEmail: '',
            ), userId: 2);
        } catch (ValidationException) {
            $threwEmpty = true;
        }
        $this->assert($threwEmpty, 'Verteiler-Modus ohne Adresse wird abgewiesen');

        // 2. CRLF-Injektion wird abgewiesen
        $threwCrlf = false;
        try {
            $service->saveCenterProfile(new SaveMailCenterProfileDto(
                serviceCenterId:           1,
                transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
                transferNotificationEmail: "hr@example.com\r\nBcc: attacker@example.com",
            ), userId: 2);
        } catch (ValidationException) {
            $threwCrlf = true;
        }
        $this->assert($threwCrlf, 'CRLF-Injektion in Verteiler-Adresse wird abgewiesen');

        // 3. Ungültige optionale E-Mail im anderen Modus wird ebenfalls abgewiesen
        $threwInvalidOptional = false;
        try {
            $service->saveCenterProfile(new SaveMailCenterProfileDto(
                serviceCenterId:           1,
                transferNotificationMode:  TransferNotificationMode::AGENTS,
                transferNotificationEmail: 'not-an-email',
            ), userId: 2);
        } catch (ValidationException) {
            $threwInvalidOptional = true;
        }
        $this->assert($threwInvalidOptional, 'Ungültige E-Mail-Adresse wird auch im Modus agents abgewiesen');

        // 4. Gültige Speicherung mit Audit-Log
        $res = $service->saveCenterProfile(new SaveMailCenterProfileDto(
            serviceCenterId:           1,
            transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
            transferNotificationEmail: 'hr-verteiler@example.com',
        ), userId: 2);
        $this->assertSame(TransferNotificationMode::DISTRIBUTION_EMAIL, $res->transferNotificationMode, 'Gültiger Verteiler-Modus gespeichert');
        $this->assertSame(1, count($auditLogs), 'Audit-Log-Eintrag erzeugt');
        $this->assertSame('distribution_email', $auditLogs[0]->newValues['transfer_notification_mode'] ?? null, 'Audit-Log enthält transfer_notification_mode');
    }

    private function testQueueNotificationMailListenerTransferModes(): void
    {
        $pdo = new F080FakePdo();
        $now = $this->now;

        $makeUser = static fn(int $id, string $username, string $email, string $first, string $last, bool $active, string $locale): User => new User(
            id:                  $id,
            roleId:              2,
            role:                UserRole::AGENT,
            roleName:            'Bearbeiter',
            username:            $username,
            email:               $email,
            passwordHash:        'hash',
            firstName:           $first,
            lastName:            $last,
            department:          null,
            phone:               null,
            isActive:            $active,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            locale:              $locale,
        );

        $users = [
            10 => $makeUser(10, 'alice', 'alice@example.com', 'Alice', 'Aktiv', true, 'de'),
            11 => $makeUser(11, 'bob', 'bob@example.com', 'Bob', 'Englisch', true, 'en'),
            12 => $makeUser(12, 'charlie', 'charlie@example.com', 'Charlie', 'OptOut', true, 'de'),
            13 => $makeUser(13, 'dora', 'dora@example.com', 'Dora', 'Inaktiv', false, 'de'),
        ];

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function findAssignedUserIds(int $centerId): array
            {
                return [10, 11, 12, 13];
            }
        };

        $prefRepo = new class($pdo) extends NotificationPreferenceRepository {
            public function isEmailEnabled(int $userId, string $eventKey): ?bool
            {
                if ($userId === 12 && $eventKey === NotificationEvent::TICKET_TRANSFERRED->value) {
                    return false;
                }
                return null;
            }
        };
        $prefService = new NotificationPreferenceService($prefRepo, $userRepo, new AuditLogRepository($pdo), $pdo);

        $enqueued = [];
        $slaRepo = new class($pdo, $enqueued) extends SlaRepository {
            /** @var list<EnqueueMailDto> */
            public array $ref;
            public function __construct(PDO $pdo, array &$enqueued)
            {
                parent::__construct($pdo);
                $this->ref = &$enqueued;
            }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
            {
                $this->ref[] = $dto;
                return count($this->ref);
            }
        };

        $profiles = [];
        $profileRepo = new class($pdo, $profiles) extends MailCenterProfileRepository {
            /** @var array<int, ?MailCenterProfile> */
            public array $ref;
            public function __construct(PDO $pdo, array &$profiles)
            {
                parent::__construct($pdo);
                $this->ref = &$profiles;
            }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile
            {
                return $this->ref[$serviceCenterId] ?? null;
            }
        };

        $listener = new QueueNotificationMailListener(
            slaRepository:                 $slaRepo,
            userRepository:                $userRepo,
            notificationPreferenceService: $prefService,
            mailCenterProfileRepository:   $profileRepo,
            serviceCenterRepository:       $scRepo,
        );

        $sourceSc = new ServiceCenter(1, 'it', 'IT', 'IT Support', null, null, null, false, true, $now, $now);
        $targetSc = new ServiceCenter(2, 'hr', 'HR', 'Personalwesen', null, 'legacy@example.com', null, true, true, $now, $now);
        $ticket = new Ticket(
            id:                  42,
            ticketNumber:        'HR#2026-12-13-0042',
            type:                TicketType::SERVICE_REQUEST,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         99,
            requesterName:       'Max Melder',
            requesterDepartment: null,
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      null,
            title:               'Neuer Arbeitsvertrag',
            description:         'Bitte an HR weiterleiten.',
            category:            'Personal',
            status:              TicketStatus::NEW,
            impact:              Impact::LOW,
            urgency:             Urgency::MEDIUM,
            priority:            Priority::P3_MEDIUM,
            customFields:        null,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $now,
            updatedAt:           $now,
            serviceCenterId:     2,
        );
        $event = new TicketTransferredEvent($ticket, $sourceSc, $targetSc, 1, 'Zuständigkeit HR', $now);

        // Fall A: Kein Profil -> Standard AGENTS (Alice DE + Bob EN; Charlie Opt-Out & Dora inaktiv übersprungen)
        $enqueued = [];
        $profiles = [];
        LocaleContext::set('de');
        $listener->handle($event);
        $this->assertSame(2, count($enqueued), 'Standard ohne Profil benachrichtigt genau die 2 aktiven berechtigten Bearbeiter');
        $recipients = array_map(static fn(EnqueueMailDto $d): string => $d->recipientEmail, $enqueued);
        $this->assertSame(['alice@example.com', 'bob@example.com'], $recipients, 'Empfänger im Standard-Modus AGENTS');
        $this->assert(str_contains($enqueued[0]->subject, 'HR#2026-12-13-0042'), 'DE-Betreff enthält Ticketnummer');
        $this->assert(str_contains($enqueued[1]->subject, 'Transferred'), 'EN-Bearbeiter erhält englische E-Mail');

        // Fall B: Modus DISTRIBUTION_EMAIL -> genau 1 Mail an Verteiler-Adresse
        $enqueued = [];
        $profiles[2] = new MailCenterProfile(
            id:                        1,
            serviceCenterId:           2,
            inboundAccountId:          null,
            outboundAccountId:         null,
            senderDisplayName:         null,
            emailSignatureHtml:        null,
            emailSignatureText:        null,
            autoReplyEnabled:          true,
            autoReplySubjectTemplate:  null,
            autoReplyBodyTemplate:     null,
            createdAt:                 $now,
            updatedAt:                 $now,
            transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
            transferNotificationEmail: 'hr-verteiler@example.com',
        );
        $listener->handle($event);
        $this->assertSame(1, count($enqueued), 'Verteiler-Modus erzeugt genau 1 Mail');
        $this->assertSame('hr-verteiler@example.com', $enqueued[0]->recipientEmail, 'Mail geht an Verteiler-Adresse');

        // Fall C: Modus DISABLED -> 0 Mails
        $enqueued = [];
        $profiles[2] = new MailCenterProfile(
            id:                        1,
            serviceCenterId:           2,
            inboundAccountId:          null,
            outboundAccountId:         null,
            senderDisplayName:         null,
            emailSignatureHtml:        null,
            emailSignatureText:        null,
            autoReplyEnabled:          true,
            autoReplySubjectTemplate:  null,
            autoReplyBodyTemplate:     null,
            createdAt:                 $now,
            updatedAt:                 $now,
            transferNotificationMode:  TransferNotificationMode::DISABLED,
            transferNotificationEmail: null,
        );
        $listener->handle($event);
        $this->assertSame(0, count($enqueued), 'Disabled-Modus versendet keine Weiterleitungs-E-Mails');
    }

    private function testMigrationsAndViewInvariants(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'database/migrations/076_add_center_transfer_notification_mode.sql',
            'database/migrations/mysql/076_add_center_transfer_notification_mode.sql',
            'database/migrations/pgsql/076_add_center_transfer_notification_mode.sql',
            'database/migrations/sqlsrv/076_add_center_transfer_notification_mode.sql',
        ] as $relPath) {
            $fullPath = $root . '/' . $relPath;
            $this->assert(is_file($fullPath), "Migration existiert: {$relPath}");
            $sql = (string) file_get_contents($fullPath);
            $this->assert(str_contains($sql, 'transfer_notification_mode'), "Migration enthält transfer_notification_mode: {$relPath}");
            $this->assert(str_contains($sql, 'transfer_notification_email'), "Migration enthält transfer_notification_email: {$relPath}");
            $this->assert(str_contains($sql, 'distribution_email'), "Migration übernimmt contact_email als distribution_email: {$relPath}");
        }

        $scView = (string) file_get_contents($root . '/views/admin/service_centers/index.php');
        $this->assert(!str_contains($scView, '<dialog'), 'Service-Center-View nutzt keine nativen <dialog>-Tags mehr');
        $this->assert(!str_contains($scView, 'name="contact_email"'), 'Service-Center-View enthält kein contact_email-Eingabefeld mehr');
        $this->assert(str_contains($scView, 'data-sc-page-tab="centers"') && str_contains($scView, 'data-sc-page-tab="groups"'), 'Service-Center-View hat beide Seiten-Tabs');
        $this->assert(str_contains($scView, 'data-sc-agents-tab="direct"') && str_contains($scView, 'data-sc-agents-tab="groups"') && str_contains($scView, 'data-sc-agents-tab="effective"'), 'Zuweisungs-Modal hat alle 3 Tabs');
        $this->assert(str_contains($scView, '/admin/mail/center-profiles/'), 'Service-Center-View verlinkt auf Center-Mail-Profile');

        $mailEditView = (string) file_get_contents($root . '/views/admin/mail/center_profile_edit.php');
        $this->assert(str_contains($mailEditView, 'name="transfer_notification_mode"'), 'Center-Mail-Profil enthält transfer_notification_mode');
        $this->assert(str_contains($mailEditView, 'name="transfer_notification_email"'), 'Center-Mail-Profil enthält transfer_notification_email');

        $dualListJs = (string) file_get_contents($root . '/public/assets/js/modules/dual_list.js');
        $this->assert(str_contains($dualListJs, 'export class DualListPicker'), 'dual_list.js exportiert DualListPicker');
    }
}
