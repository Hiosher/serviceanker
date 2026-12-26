<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketAutoCloseConfigDto;
use App\DTOs\TicketStateMachineConfigDto;
use App\Enums\Impact;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Enums\Priority;
use App\Enums\StateMachineMode;
use App\Enums\SystemEmailTemplate;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueCsatFeedbackListener;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\Listeners\QueueWebhookEventListener;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\CsatService;
use App\Services\NotificationPreferenceService;
use App\Services\SlaCalculatorService;
use App\Services\TicketAutoCloseService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\InMemorySettingsStatementF112')) {
    final class InMemorySettingsStatementF112 extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows = [];
        private int $cursor = 0;
        private int $affected = 0;

        /**
         * @param callable(array<string, mixed>): array{rows: list<array<string, mixed>>, affected: int} $executor
         */
        public function __construct(private $executor) {}

        public function execute(?array $params = null): bool
        {
            $result = ($this->executor)($params ?? []);
            $this->rows = $result['rows'];
            $this->affected = $result['affected'];
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }

        public function rowCount(): int
        {
            return $this->affected;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryAutoClosePdoF112')) {
    final class InMemoryAutoClosePdoF112 extends PDO
    {
        /** @var array<string, string> */
        public array $settings = [];
        /** @var array<int, int> ticketId => pending approvals count */
        public array $pendingApprovals = [];
        public bool $inTx = false;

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

        public function lastInsertId(?string $name = null): string|false
        {
            return '1';
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $normalized = preg_replace('/\s+/', ' ', trim($query)) ?? $query;

            return new InMemorySettingsStatementF112(function (array $params) use ($normalized): array {
                if (stripos($normalized, 'FROM `system_settings`') !== false && stripos($normalized, 'SELECT COUNT(*)') !== false) {
                    $key = (string) ($params[':key'] ?? '');
                    return ['rows' => [[isset($this->settings[$key]) ? 1 : 0]], 'affected' => 0];
                }

                if (stripos($normalized, 'FROM `system_settings`') !== false && stripos($normalized, 'SELECT `setting_key`') !== false) {
                    $rows = [];
                    foreach ($params as $val) {
                        $k = (string) $val;
                        if (array_key_exists($k, $this->settings)) {
                            $rows[] = ['setting_key' => $k, 'setting_value' => $this->settings[$k]];
                        }
                    }
                    return ['rows' => $rows, 'affected' => count($rows)];
                }

                if (stripos($normalized, 'UPDATE `system_settings`') !== false) {
                    $key = (string) ($params[':key'] ?? '');
                    $this->settings[$key] = (string) ($params[':val'] ?? '');
                    return ['rows' => [], 'affected' => 1];
                }

                if (stripos($normalized, 'INSERT INTO `system_settings`') !== false) {
                    $key = (string) ($params[':key'] ?? '');
                    $this->settings[$key] = (string) ($params[':val'] ?? '');
                    return ['rows' => [], 'affected' => 1];
                }

                if (stripos($normalized, 'FROM `ticket_approvals`') !== false) {
                    $tid = (int) ($params[':ticket_id'] ?? 0);
                    return ['rows' => [[$this->pendingApprovals[$tid] ?? 0]], 'affected' => 0];
                }

                return ['rows' => [], 'affected' => 0];
            });
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryTicketRepoF112')) {
    final class InMemoryTicketRepoF112 extends TicketRepository
    {
        /** @var array<int, Ticket> */
        public array $tickets = [];
        /** @var array<int, list<TicketComment>> */
        public array $comments = [];
        /** @var array<int, int> */
        public array $openSubtasks = [];
        /** @var array<int, int> */
        public array $openCollaborations = [];
        /** @var array<int, int> */
        public array $openChildren = [];
        public int $nextCommentId = 1;
        public bool $forceVersionConflict = false;
        /** @var list<int> */
        public array $warningClearedForIds = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?Ticket
        {
            return $this->tickets[$id] ?? null;
        }

        public function findResolvedTicketsForAutoClose(?array $enabledTypes = null): array
        {
            $result = [];
            foreach ($this->tickets as $ticket) {
                if ($ticket->status !== TicketStatus::RESOLVED || $ticket->resolvedAt === null) {
                    continue;
                }
                if ($enabledTypes !== null && !in_array($ticket->type->value, $enabledTypes, true)) {
                    continue;
                }
                $result[] = $ticket;
            }
            return $result;
        }

        public function markAutoCloseWarningSent(int $ticketId, DateTimeImmutable $nowUtc): bool
        {
            $t = $this->tickets[$ticketId] ?? null;
            if ($t === null || $t->status !== TicketStatus::RESOLVED || $t->autoCloseWarningSentAt !== null) {
                return false;
            }
            $this->tickets[$ticketId] = $this->cloneTicket($t, autoCloseWarningSentAt: $nowUtc);
            return true;
        }

        public function clearAutoCloseWarningSentAt(int $ticketId): void
        {
            $t = $this->tickets[$ticketId] ?? null;
            if ($t !== null && $t->autoCloseWarningSentAt !== null) {
                $this->warningClearedForIds[] = $ticketId;
                $this->tickets[$ticketId] = $this->cloneTicket($t, autoCloseWarningSentAt: null, clearWarning: true);
            }
        }

        public function updateAutoCloseExempt(int $ticketId, bool $exempt, DateTimeImmutable $nowUtc): bool
        {
            $t = $this->tickets[$ticketId] ?? null;
            if ($t === null) {
                return false;
            }
            $this->tickets[$ticketId] = $this->cloneTicket($t, autoCloseExempt: $exempt, updatedAt: $nowUtc);
            return true;
        }

        public function updateStatusWithOptimisticLock(
            int $ticketId,
            TicketStatus $newStatus,
            ?string $resolutionSummary,
            ?DateTimeImmutable $resolvedAtUtc,
            ?DateTimeImmutable $closedAtUtc,
            int $expectedVersion,
            DateTimeImmutable $nowUtc,
        ): bool {
            if ($this->forceVersionConflict) {
                return false;
            }
            $t = $this->tickets[$ticketId] ?? null;
            if ($t === null || $t->version !== $expectedVersion) {
                return false;
            }
            $this->tickets[$ticketId] = $this->cloneTicket(
                $t,
                status: $newStatus,
                resolutionSummary: $resolutionSummary,
                resolvedAt: $resolvedAtUtc,
                closedAt: $closedAtUtc,
                clearResolved: $resolvedAtUtc === null,
                clearClosed: $closedAtUtc === null,
                version: $t->version + 1,
                updatedAt: $nowUtc,
            );
            return true;
        }

        public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int
        {
            $id = $this->nextCommentId++;
            $this->comments[$ticketId][] = new TicketComment(
                id:         $id,
                ticketId:   $ticketId,
                authorId:   $authorId,
                authorName: 'User #' . $authorId,
                authorRole: UserRole::REQUESTER,
                body:       $body,
                isInternal: $isInternal,
                createdAt:  $nowUtc,
            );
            return $id;
        }

        public function insertSystemComment(int $ticketId, string $body, DateTimeImmutable $nowUtc, bool $isInternal = false): int
        {
            $id = $this->nextCommentId++;
            $this->comments[$ticketId][] = new TicketComment(
                id:         $id,
                ticketId:   $ticketId,
                authorId:   null,
                authorName: 'System',
                authorRole: UserRole::ADMIN,
                body:       $body,
                isInternal: $isInternal,
                createdAt:  $nowUtc,
            );
            return $id;
        }

        public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array
        {
            return $this->comments[$ticketId] ?? [];
        }

        public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {}

        public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}

        public function countOpenSubtasks(int $ticketId): int
        {
            return $this->openSubtasks[$ticketId] ?? 0;
        }

        public function countOpenCollaborations(int $ticketId): int
        {
            return $this->openCollaborations[$ticketId] ?? 0;
        }

        public function countOpenChildTickets(int $masterTicketId): int
        {
            return $this->openChildren[$masterTicketId] ?? 0;
        }

        private function cloneTicket(
            Ticket $t,
            ?TicketStatus $status = null,
            ?string $resolutionSummary = null,
            ?DateTimeImmutable $resolvedAt = null,
            ?DateTimeImmutable $closedAt = null,
            bool $clearResolved = false,
            bool $clearClosed = false,
            ?int $version = null,
            ?DateTimeImmutable $updatedAt = null,
            ?DateTimeImmutable $autoCloseWarningSentAt = null,
            bool $clearWarning = false,
            ?bool $autoCloseExempt = null,
        ): Ticket {
            return new Ticket(
                id:                     $t->id,
                ticketNumber:           $t->ticketNumber,
                type:                   $t->type,
                catalogItemId:          $t->catalogItemId,
                catalogItemName:        $t->catalogItemName,
                requesterId:            $t->requesterId,
                requesterName:          $t->requesterName,
                requesterDepartment:    $t->requesterDepartment,
                assignedAgentId:        $t->assignedAgentId,
                assignedAgentName:      $t->assignedAgentName,
                masterTicketId:         $t->masterTicketId,
                title:                  $t->title,
                description:            $t->description,
                category:               $t->category,
                status:                 $status ?? $t->status,
                impact:                 $t->impact,
                urgency:                $t->urgency,
                priority:               $t->priority,
                customFields:           $t->customFields,
                resolutionSummary:      $resolutionSummary ?? $t->resolutionSummary,
                version:                $version ?? $t->version,
                resolvedAt:             $clearResolved ? null : ($resolvedAt ?? $t->resolvedAt),
                closedAt:               $clearClosed ? null : ($closedAt ?? $t->closedAt),
                createdAt:              $t->createdAt,
                updatedAt:              $updatedAt ?? $t->updatedAt,
                serviceCenterId:        $t->serviceCenterId,
                serviceCenterName:      $t->serviceCenterName,
                requesterEmail:         $t->requesterEmail,
                autoCloseWarningSentAt: $clearWarning ? null : ($autoCloseWarningSentAt ?? $t->autoCloseWarningSentAt),
                autoCloseExempt:        $autoCloseExempt ?? $t->autoCloseExempt,
            );
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryAuditLogRepoF112')) {
    final class InMemoryAuditLogRepoF112 extends AuditLogRepository
    {
        /** @var list<RecordAuditLogDto> */
        public array $entries = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
        {
            $this->entries[] = $dto;
            return count($this->entries);
        }
    }
}

if (!class_exists('Tests\Unit\InMemorySlaRepoF112')) {
    final class InMemorySlaRepoF112 extends SlaRepository
    {
        /** @var list<EnqueueMailDto> */
        public array $mails = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
        {
            $this->mails[] = $dto;
            return count($this->mails);
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryUserRepoF112')) {
    final class InMemoryUserRepoF112 extends UserRepository
    {
        /** @var array<int, User> */
        public array $users = [];
        /** @var array<int, list<string>> */
        public array $rolePermissions = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?User
        {
            return $this->users[$id] ?? null;
        }

        public function findPermissionSlugsByRoleId(int $roleId): array
        {
            return $this->rolePermissions[$roleId] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryServiceCenterRepoF112')) {
    final class InMemoryServiceCenterRepoF112 extends ServiceCenterRepository
    {
        /** @var array<int, ServiceCenter> */
        public array $centers = [];
        /** @var array<string, bool> "centerId:userId" => true */
        public array $memberships = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?ServiceCenter
        {
            return $this->centers[$id] ?? null;
        }

        public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool
        {
            return !empty($this->memberships[$serviceCenterId . ':' . $userId]);
        }
    }
}

if (!class_exists('Tests\Unit\MutableClockF112')) {
    final class MutableClockF112 implements ClockInterface
    {
        public function __construct(public DateTimeImmutable $current) {}

        public function now(): DateTimeImmutable
        {
            return $this->current;
        }
    }
}

final class TicketAutoCloseTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testDefaultConfigValidationSaveAndIndependenceFromStateMachineReset();
        $this->testFreshTicketPreWarningAndClosureLifecycle();
        $this->testLegacyOverdueTicketReceivesWarningGraceBeforeClose();
        $this->testClosureWithoutWarningAndSuppressedClosureEmail();
        $this->testAllFiveBlockingGuardsAndPreviewStats();
        $this->testPerTicketExemptSecurityAndAudit();
        $this->testAutoReopenOnResolvedCommentsAndMatrixRespect();
        $this->testListenersWebhookPayloadAndNoDuplicateStatusMail();
        $this->testEnumsNotificationDefaultsAndMigrationsParity();

        echo "[OK] TicketAutoCloseTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDefaultConfigValidationSaveAndIndependenceFromStateMachineReset(): void
    {
        $pdo = new InMemoryAutoClosePdoF112();
        $clock = new MutableClockF112(new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC')));
        $auditRepo = new InMemoryAuditLogRepoF112($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $service = new TicketAutoCloseService(pdo: $pdo, auditLogger: $auditLogger, clock: $clock);

        $default = $service->getConfiguration();
        $this->assertTrue($default->enabled, 'Standardmäßig muss Auto-Close aktiviert sein');
        $this->assertTrue($default->closeAfterDays === 7, 'Standard-Frist muss 7 Tage sein');
        $this->assertTrue($default->enabledTypes === ['incident', 'service_request'], 'Standard-Typen müssen Incident & Service Request sein');
        $this->assertTrue($default->warningEnabled, 'Vorwarnung muss standardmäßig aktiviert sein');
        $this->assertTrue($default->warningDaysBefore === 2, 'Standard-Vorwarnung muss 2 Tage vorher sein');
        $this->assertTrue($default->sendClosureEmail, 'Abschluss-E-Mail muss standardmäßig aktiviert sein');

        // Ungültige Konfigurationen müssen ValidationException werfen
        $this->assertThrows(ValidationException::class, static function () use ($service): void {
            $service->saveConfiguration(new TicketAutoCloseConfigDto(true, 0, ['incident'], false, 1, true, ''), 10);
        }, 'closeAfterDays = 0 muss abgelehnt werden');

        $this->assertThrows(ValidationException::class, static function () use ($service): void {
            $service->saveConfiguration(new TicketAutoCloseConfigDto(true, 366, ['incident'], false, 1, true, ''), 10);
        }, 'closeAfterDays = 366 muss abgelehnt werden');

        $this->assertThrows(ValidationException::class, static function () use ($service): void {
            $service->saveConfiguration(new TicketAutoCloseConfigDto(true, 7, [], false, 1, true, ''), 10);
        }, 'Aktiviertes Auto-Close ohne Ticket-Typ muss abgelehnt werden');

        $this->assertThrows(ValidationException::class, static function () use ($service): void {
            $service->saveConfiguration(new TicketAutoCloseConfigDto(true, 1, ['incident'], true, 1, true, ''), 10);
        }, 'Vorwarnung bei 1 Tag Schließfrist muss abgelehnt werden');

        $this->assertThrows(ValidationException::class, static function () use ($service): void {
            $service->saveConfiguration(new TicketAutoCloseConfigDto(true, 5, ['incident'], true, 5, true, ''), 10);
        }, 'warningDaysBefore >= closeAfterDays muss abgelehnt werden');

        // Gültige Konfiguration speichern
        $saved = $service->saveConfiguration(new TicketAutoCloseConfigDto(
            enabled:           true,
            closeAfterDays:    10,
            enabledTypes:      ['incident', 'problem'],
            warningEnabled:    true,
            warningDaysBefore: 3,
            sendClosureEmail:  false,
            closureComment:    'Automatisch nach {days} Tagen geschlossen.',
        ), actorUserId: 42, ipAddress: '127.0.0.1', userAgent: 'UnitTest');

        $this->assertTrue($saved->closeAfterDays === 10, 'Gespeicherte Frist muss 10 sein');
        $reloaded = $service->getConfiguration();
        $this->assertTrue($reloaded->closeAfterDays === 10, 'Geladene Frist muss 10 sein');
        $this->assertTrue($reloaded->enabledTypes === ['incident', 'problem'], 'Geladene Ticket-Typen müssen gespeichert bleiben');
        $this->assertTrue($reloaded->warningDaysBefore === 3, 'Vorwarnfrist muss 3 sein');
        $this->assertFalse($reloaded->sendClosureEmail, 'sendClosureEmail muss false bleiben');
        $this->assertTrue($reloaded->closureComment === 'Automatisch nach {days} Tagen geschlossen.', 'Kommentar muss gespeichert sein');

        // Reset der TicketStateMachine auf ITIL-Standard darf Auto-Close NICHT verändern
        $stateMachine = new TicketStateMachine($pdo, $auditLogger, $clock);
        $stateMachine->resetToItilDefaults(actorUserId: 42);
        $afterReset = $service->getConfiguration();
        $this->assertTrue($afterReset->closeAfterDays === 10, 'Matrix-Reset darf Auto-Close-Frist nicht überschreiben');
        $this->assertTrue($afterReset->enabledTypes === ['incident', 'problem'], 'Matrix-Reset darf Auto-Close-Typen nicht überschreiben');
        $this->assertFalse($afterReset->sendClosureEmail, 'Matrix-Reset darf Abschluss-Mail-Schalter nicht überschreiben');
        $this->assertTrue($auditRepo->entries[0]->action === 'ticket_auto_close_updated', 'Audit-Log für Auto-Close-Konfiguration muss geschrieben sein');
    }

    private function testFreshTicketPreWarningAndClosureLifecycle(): void
    {
        $env = $this->createEnv('2026-12-01 08:00:00');
        $resolvedAt = new DateTimeImmutable('2026-12-01 08:00:00', new DateTimeZone('UTC'));

        $env['ticketRepo']->tickets[101] = $this->makeTicket(
            id: 101,
            type: TicketType::INCIDENT,
            status: TicketStatus::RESOLVED,
            resolvedAt: $resolvedAt,
        );
        // Problem-Ticket ist im Default ausgeschlossen
        $env['ticketRepo']->tickets[102] = $this->makeTicket(
            id: 102,
            type: TicketType::PROBLEM,
            status: TicketStatus::RESOLVED,
            resolvedAt: new DateTimeImmutable('2026-11-01 08:00:00', new DateTimeZone('UTC')),
        );

        // Tag 4 (noch nicht fällig)
        $env['clock']->current = new DateTimeImmutable('2026-12-05 08:00:00', new DateTimeZone('UTC'));
        $r1 = $env['service']->processDueTickets();
        $this->assertTrue($r1->checked === 1, 'Nur 1 Incident-Ticket darf geprüft werden (Problem ausgeschlossen)');
        $this->assertTrue($r1->warningsSent === 0 && $r1->closed === 0, 'An Tag 4 darf weder vorgewarnt noch geschlossen werden');

        // Tag 5 (7 - 2 = 5 -> Vorwarnung fällig)
        $env['clock']->current = new DateTimeImmutable('2026-12-06 08:00:00', new DateTimeZone('UTC'));
        $r2 = $env['service']->processDueTickets();
        $this->assertTrue($r2->warningsSent === 1 && $r2->closed === 0, 'An Tag 5 muss genau 1 Vorwarnung gesendet werden');
        $this->assertTrue($env['ticketRepo']->tickets[101]->autoCloseWarningSentAt !== null, 'Vorwarnzeitstempel muss gesetzt sein');
        $this->assertTrue(count($env['slaRepo']->mails) === 1, 'Genau 1 Vorwarn-E-Mail muss in der Mail-Queue liegen');
        $this->assertTrue($env['slaRepo']->mails[0]->eventName === NotificationEvent::TICKET_AUTO_CLOSE_WARNING->value, 'E-Mail-Event muss ticket.auto_close_warning sein');

        // Tag 6 (bereits vorgewarnt, noch nicht Tag 7)
        $env['clock']->current = new DateTimeImmutable('2026-12-07 08:00:00', new DateTimeZone('UTC'));
        $r3 = $env['service']->processDueTickets();
        $this->assertTrue($r3->warningsSent === 0 && $r3->closed === 0, 'An Tag 6 darf keine zweite Vorwarnung und kein vorzeitiges Schließen erfolgen');

        // Tag 7 (Schließung fällig)
        $env['clock']->current = new DateTimeImmutable('2026-12-08 08:00:00', new DateTimeZone('UTC'));
        $r4 = $env['service']->processDueTickets();
        $this->assertTrue($r4->closed === 1 && $r4->warningsSent === 0, 'An Tag 7 muss das Ticket automatisch geschlossen werden');
        $closedTicket = $env['ticketRepo']->tickets[101];
        $this->assertTrue($closedTicket->status === TicketStatus::CLOSED, 'Ticketstatus muss CLOSED sein');
        $this->assertTrue($closedTicket->closedAt !== null, 'closed_at muss gesetzt sein');

        // Öffentlicher Systemkommentar ohne user_id = 1
        $comments = $env['ticketRepo']->comments[101] ?? [];
        $this->assertTrue(count($comments) === 1, 'Genau 1 öffentlicher Systemkommentar muss erstellt worden sein');
        $this->assertTrue($comments[0]->authorId === null && $comments[0]->isSystem(), 'Systemkommentar muss authorId = null besitzen');
        $this->assertFalse($comments[0]->isInternal, 'Systemkommentar muss öffentlich sein');

        // Dedizierte Abschluss-E-Mail (und keine doppelte status_changed Mail)
        $this->assertTrue(count($env['slaRepo']->mails) === 2, 'Insgesamt genau 2 E-Mails (Vorwarnung + Auto-Close)');
        $this->assertTrue($env['slaRepo']->mails[1]->eventName === NotificationEvent::TICKET_AUTO_CLOSED->value, 'Abschluss-E-Mail muss ticket.auto_closed sein');

        // Audit-Log enthält auto_close_warning_sent & auto_closed mit actorUserId = null
        $actions = array_map(static fn(RecordAuditLogDto $e): string => $e->action, $env['auditRepo']->entries);
        $this->assertTrue(in_array('auto_close_warning_sent', $actions, true), 'Audit-Log muss auto_close_warning_sent enthalten');
        $this->assertTrue(in_array('auto_closed', $actions, true), 'Audit-Log muss auto_closed enthalten');
        foreach ($env['auditRepo']->entries as $entry) {
            $this->assertTrue($entry->actorUserId === null, 'CLI-Auto-Close Audit-Einträge müssen actorUserId = null haben');
        }
    }

    private function testLegacyOverdueTicketReceivesWarningGraceBeforeClose(): void
    {
        $env = $this->createEnv('2026-12-10 12:00:00');
        // Altticket bereits vor 30 Tagen gelöst, aber noch nie vorgewarnt
        $env['ticketRepo']->tickets[201] = $this->makeTicket(
            id: 201,
            type: TicketType::SERVICE_REQUEST,
            status: TicketStatus::RESOLVED,
            resolvedAt: new DateTimeImmutable('2026-11-10 12:00:00', new DateTimeZone('UTC')),
        );

        // Lauf 1: Altticket erhält zuerst die Vorwarnung und wird NICHT sofort geschlossen
        $r1 = $env['service']->processDueTickets();
        $this->assertTrue($r1->warningsSent === 1 && $r1->closed === 0, 'Überfälliges Altticket muss bei aktiver Vorwarnung zuerst vorgewarnt werden');
        $this->assertTrue($env['ticketRepo']->tickets[201]->status === TicketStatus::RESOLVED, 'Altticket muss während Vorwarn-Schonfrist RESOLVED bleiben');

        // Lauf 2 (+1 Tag): noch innerhalb der 2-tägigen Vorwarn-Schonfrist
        $env['clock']->current = new DateTimeImmutable('2026-12-11 12:00:00', new DateTimeZone('UTC'));
        $r2 = $env['service']->processDueTickets();
        $this->assertTrue($r2->closed === 0 && $r2->warningsSent === 0, 'Altticket darf nach 1 Tag Schonfrist noch nicht schließen');

        // Lauf 3 (+2 Tage): Schonfrist abgelaufen -> Schließung
        $env['clock']->current = new DateTimeImmutable('2026-12-12 12:00:00', new DateTimeZone('UTC'));
        $r3 = $env['service']->processDueTickets();
        $this->assertTrue($r3->closed === 1, 'Altticket muss nach Ablauf der 2-tägigen Vorwarn-Schonfrist schließen');
        $this->assertTrue($env['ticketRepo']->tickets[201]->status === TicketStatus::CLOSED, 'Altticket muss nach Schonfrist CLOSED sein');
    }

    private function testClosureWithoutWarningAndSuppressedClosureEmail(): void
    {
        $env = $this->createEnv('2026-12-10 12:00:00');
        $env['service']->saveConfiguration(new TicketAutoCloseConfigDto(
            enabled:           true,
            closeAfterDays:    5,
            enabledTypes:      ['incident'],
            warningEnabled:    false,
            warningDaysBefore: 1,
            sendClosureEmail:  false,
            closureComment:    'Still nach {days} Tagen geschlossen.',
        ), actorUserId: 1);

        $env['ticketRepo']->tickets[301] = $this->makeTicket(
            id: 301,
            type: TicketType::INCIDENT,
            status: TicketStatus::RESOLVED,
            resolvedAt: new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('UTC')),
        );

        $r = $env['service']->processDueTickets();
        $this->assertTrue($r->closed === 1 && $r->warningsSent === 0, 'Ohne Vorwarnung muss überfälliges Ticket direkt schließen');
        $this->assertTrue(count($env['slaRepo']->mails) === 0, 'Bei deaktivierter Abschluss-E-Mail darf keine E-Mail versendet werden');
        $this->assertTrue(
            ($env['ticketRepo']->comments[301][0]->body ?? '') === 'Still nach 5 Tagen geschlossen.',
            'Benutzerdefinierter Kommentar muss {days} ersetzen'
        );
    }

    private function testAllFiveBlockingGuardsAndPreviewStats(): void
    {
        $env = $this->createEnv('2026-12-20 12:00:00');
        $oldResolved = new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('UTC'));

        // 1. Per-Ticket Opt-out
        $env['ticketRepo']->tickets[401] = $this->makeTicket(401, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved, autoCloseExempt: true);
        // 2. Offene Genehmigung
        $env['ticketRepo']->tickets[402] = $this->makeTicket(402, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved);
        $env['pdo']->pendingApprovals[402] = 1;
        // 3. Offene Kollaboration
        $env['ticketRepo']->tickets[403] = $this->makeTicket(403, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved);
        $env['ticketRepo']->openCollaborations[403] = 2;
        // 4. Offene Unteraufgabe
        $env['ticketRepo']->tickets[404] = $this->makeTicket(404, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved);
        $env['ticketRepo']->openSubtasks[404] = 1;
        // 5. Master mit offenen Child-Tickets
        $env['ticketRepo']->tickets[405] = $this->makeTicket(405, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved);
        $env['ticketRepo']->openChildren[405] = 3;
        // 6. Unblockiertes fälliges Ticket (bereits vorgewarnt)
        $env['ticketRepo']->tickets[406] = $this->makeTicket(
            406,
            TicketType::INCIDENT,
            TicketStatus::RESOLVED,
            $oldResolved,
            autoCloseWarningSentAt: new DateTimeImmutable('2026-12-15 12:00:00', new DateTimeZone('UTC')),
        );
        // 7. Unblockiertes Ticket fällig zur Vorwarnung
        $env['ticketRepo']->tickets[407] = $this->makeTicket(407, TicketType::INCIDENT, TicketStatus::RESOLVED, $oldResolved);

        $preview = $env['service']->getPreviewStats();
        $this->assertTrue($preview->totalResolvedCount === 7, 'Vorschau muss 7 gelöste Tickets zählen');
        $this->assertTrue($preview->exemptCount === 1, 'Vorschau muss 1 ausgenommenes Ticket zählen');
        $this->assertTrue($preview->blockedCount === 4, 'Vorschau muss 4 blockierte Tickets zählen');
        $this->assertTrue($preview->dueForCloseCount === 1, 'Vorschau muss 1 zum Schließen fälliges Ticket zählen');
        $this->assertTrue($preview->dueForWarningCount === 1, 'Vorschau muss 1 zur Vorwarnung fälliges Ticket zählen');

        // Detail-Status je Sperre prüfen
        $this->assertTrue($env['service']->getTicketStatusSummary($env['ticketRepo']->tickets[401])->isExempt, '401 muss als ausgenommen erkannt werden');
        $this->assertTrue(in_array(TicketAutoCloseService::BLOCK_PENDING_APPROVALS, $env['service']->getTicketStatusSummary($env['ticketRepo']->tickets[402])->blockingReasons, true), '402 muss pending_approvals melden');
        $this->assertTrue(in_array(TicketAutoCloseService::BLOCK_OPEN_COLLABORATIONS, $env['service']->getTicketStatusSummary($env['ticketRepo']->tickets[403])->blockingReasons, true), '403 muss open_collaborations melden');
        $this->assertTrue(in_array(TicketAutoCloseService::BLOCK_OPEN_SUBTASKS, $env['service']->getTicketStatusSummary($env['ticketRepo']->tickets[404])->blockingReasons, true), '404 muss open_subtasks melden');
        $this->assertTrue(in_array(TicketAutoCloseService::BLOCK_OPEN_CHILD_TICKETS, $env['service']->getTicketStatusSummary($env['ticketRepo']->tickets[405])->blockingReasons, true), '405 muss open_child_tickets melden');

        $run = $env['service']->processDueTickets();
        $this->assertTrue($run->skippedExempt === 1, 'Genau 1 Ticket wegen Ausnahme übersprungen');
        $this->assertTrue($run->skippedBlocked === 4, 'Genau 4 Tickets wegen Sperren übersprungen');
        $this->assertTrue($run->warningsSent === 1, 'Genau 1 Vorwarnung (Ticket 407)');
        $this->assertTrue($run->closed === 1, 'Genau 1 Schließung (Ticket 406)');
        $this->assertTrue($env['ticketRepo']->tickets[401]->status === TicketStatus::RESOLVED, '401 darf nicht geschlossen werden');
        $this->assertTrue($env['ticketRepo']->tickets[402]->status === TicketStatus::RESOLVED, '402 darf nicht geschlossen werden');
        $this->assertTrue($env['ticketRepo']->tickets[403]->status === TicketStatus::RESOLVED, '403 darf nicht geschlossen werden');
        $this->assertTrue($env['ticketRepo']->tickets[404]->status === TicketStatus::RESOLVED, '404 darf nicht geschlossen werden');
        $this->assertTrue($env['ticketRepo']->tickets[405]->status === TicketStatus::RESOLVED, '405 darf nicht geschlossen werden');
    }

    private function testPerTicketExemptSecurityAndAudit(): void
    {
        $env = $this->createEnv('2026-12-10 10:00:00');
        $env['scRepo']->centers[2] = new ServiceCenter(id: 2, slug: 'hr', codePrefix: 'HR', name: 'HR Confidential', isConfidential: true);
        $env['scRepo']->memberships['2:20'] = true;

        $env['userRepo']->users[10] = $this->makeUser(10, UserRole::REQUESTER, 'requester');
        $env['userRepo']->users[11] = $this->makeUser(11, UserRole::REVISOR, 'revisor');
        $env['userRepo']->users[12] = $this->makeUser(12, UserRole::APPROVER, 'approver');
        $env['userRepo']->users[13] = $this->makeUser(13, UserRole::AGENT, 'agent'); // nicht im Center 2
        $env['userRepo']->users[14] = $this->makeUser(14, UserRole::ADMIN, 'custom_admin_clone'); // base_role=admin, aber NICHT role_slug=admin!
        $env['userRepo']->users[20] = $this->makeUser(20, UserRole::AGENT, 'agent'); // im Center 2
        $env['userRepo']->users[1]  = $this->makeUser(1, UserRole::ADMIN, 'admin'); // echter System-Admin

        $env['ticketRepo']->tickets[501] = $this->makeTicket(
            501,
            TicketType::INCIDENT,
            TicketStatus::RESOLVED,
            new DateTimeImmutable('2026-12-08 10:00:00', new DateTimeZone('UTC')),
            serviceCenterId: 2,
        );

        foreach ([
            [10, UserRole::REQUESTER, 'Requester'],
            [11, UserRole::REVISOR, 'Revisor'],
            [12, UserRole::APPROVER, 'Approver'],
            [13, UserRole::AGENT, 'Unzugeordneter Agent'],
            [14, UserRole::ADMIN, 'Custom-Rolle mit base_role=admin'],
        ] as [$uid, $role, $label]) {
            $this->assertThrows(AuthorizationException::class, static function () use ($env, $uid, $role): void {
                $env['service']->setTicketExempt(501, true, $uid, $role);
            }, "{$label} darf Auto-Close-Ausnahme im vertraulichen Center nicht setzen");
        }

        // Zugeordneter Agent darf aussetzen & wieder aktivieren
        $updated = $env['service']->setTicketExempt(501, true, 20, UserRole::AGENT);
        $this->assertTrue($updated->autoCloseExempt, 'Zugeordneter Agent muss Ausnahme setzen dürfen');

        // Echter System-Admin darf Ausnahme wieder aufheben
        $resumed = $env['service']->setTicketExempt(501, false, 1, UserRole::ADMIN);
        $this->assertFalse($resumed->autoCloseExempt, 'Echter System-Admin muss Ausnahme aufheben dürfen');

        $exemptAudits = array_values(array_filter(
            $env['auditRepo']->entries,
            static fn(RecordAuditLogDto $e): bool => $e->action === 'auto_close_exempt_updated'
        ));
        $this->assertTrue(count($exemptAudits) === 2, 'Beide Opt-out-Umschaltungen müssen im Audit-Log stehen');
    }

    private function testAutoReopenOnResolvedCommentsAndMatrixRespect(): void
    {
        $pdo = new InMemoryAutoClosePdoF112();
        $clock = new MutableClockF112(new DateTimeImmutable('2026-12-10 10:00:00', new DateTimeZone('UTC')));
        $ticketRepo = new InMemoryTicketRepoF112($pdo);
        $slaRepo = new InMemorySlaRepoF112($pdo);
        $userRepo = new InMemoryUserRepoF112($pdo);
        $auditRepo = new InMemoryAuditLogRepoF112($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $dispatcher = new EventDispatcher();
        $dispatched = [];
        $dispatcher->listen(TicketStatusChangedEvent::class, static function (object $e) use (&$dispatched): void {
            $dispatched[] = $e;
        });

        $userRepo->users[10] = $this->makeUser(10, UserRole::REQUESTER, 'requester');
        $userRepo->users[20] = $this->makeUser(20, UserRole::AGENT, 'agent');
        $userRepo->users[30] = $this->makeUser(30, UserRole::REQUESTER, 'requester'); // Dritter per E-Mail

        $stateMachine = new TicketStateMachine($pdo, $auditLogger, $clock);
        $slaCalc = new SlaCalculatorService($clock, $slaRepo, $ticketRepo, $userRepo, $auditLogger, $pdo);
        $ticketService = new TicketService(
            pdo:               $pdo,
            ticketRepository:  $ticketRepo,
            userRepository:    $userRepo,
            slaRepository:     $slaRepo,
            stateMachine:      $stateMachine,
            catalogValidator:  new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:    new \App\Services\PriorityMatrixService($slaCalc, $clock),
            slaCalculator:     $slaCalc,
            attachmentService: new \App\Services\AttachmentService($ticketRepo, $clock, sys_get_temp_dir()),
            auditLogger:       $auditLogger,
            eventDispatcher:   $dispatcher,
            clock:             $clock,
        );

        $resolvedAt = new DateTimeImmutable('2026-12-08 10:00:00', new DateTimeZone('UTC'));
        $warnAt     = new DateTimeImmutable('2026-12-09 10:00:00', new DateTimeZone('UTC'));

        // 1. Öffentlicher Bearbeiter-Kommentar im Portal eröffnet RESOLVED NICHT wieder
        $ticketRepo->tickets[601] = $this->makeTicket(601, TicketType::INCIDENT, TicketStatus::RESOLVED, $resolvedAt, autoCloseWarningSentAt: $warnAt, autoCloseExempt: true);
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId:   601,
            authorId:   20,
            authorRole: UserRole::AGENT,
            body:       'Noch ein ergänzender Hinweis zur Lösung.',
            isInternal: false,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'UnitTest',
        ));
        $this->assertTrue($ticketRepo->tickets[601]->status === TicketStatus::RESOLVED, 'Öffentlicher Bearbeiter-Kommentar darf RESOLVED nicht wiedereröffnen');

        // 2. Melder-Kommentar im Portal eröffnet RESOLVED wieder, löscht resolved_at + warning_sent_at, erhält auto_close_exempt
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId:   601,
            authorId:   10,
            authorRole: UserRole::REQUESTER,
            body:       'Das Problem tritt leider wieder auf.',
            isInternal: false,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'UnitTest',
        ));
        $this->assertTrue($ticketRepo->tickets[601]->status === TicketStatus::IN_PROGRESS, 'Melder-Kommentar muss RESOLVED auf IN_PROGRESS wiedereröffnen');
        $this->assertTrue($ticketRepo->tickets[601]->resolvedAt === null, 'resolved_at muss bei Auto-Wiedereröffnung zurückgesetzt werden');
        $this->assertTrue($ticketRepo->tickets[601]->autoCloseWarningSentAt === null, 'auto_close_warning_sent_at muss bei Auto-Wiedereröffnung zurückgesetzt werden');
        $this->assertTrue($ticketRepo->tickets[601]->autoCloseExempt === true, 'Dauerhaftes Per-Ticket-Opt-out muss über Wiedereröffnung erhalten bleiben');
        $this->assertTrue(count($dispatched) === 1 && $dispatched[0]->previousStatus === TicketStatus::RESOLVED && $dispatched[0]->newStatus === TicketStatus::IN_PROGRESS, 'TicketStatusChangedEvent muss bei Auto-Wiedereröffnung gefeuert werden');

        // 3. Eingehende E-Mail eines externen Dritten (isEmail=true) eröffnet RESOLVED ebenfalls wieder
        $ticketRepo->tickets[602] = $this->makeTicket(602, TicketType::INCIDENT, TicketStatus::RESOLVED, $resolvedAt, autoCloseWarningSentAt: $warnAt);
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId:   602,
            authorId:   30,
            authorRole: UserRole::REQUESTER,
            body:       'Rückmeldung externer Partner per E-Mail.',
            isInternal: false,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'UnitTest',
            isEmail:    true,
        ));
        $this->assertTrue($ticketRepo->tickets[602]->status === TicketStatus::IN_PROGRESS, 'Eingehende E-Mail externer Dritter muss RESOLVED wiedereröffnen');

        // 4. Wenn CUSTOM-Matrix RESOLVED -> IN_PROGRESS für Melder sperrt, erfolgt KEINE Auto-Wiedereröffnung
        $customReq = TicketStateMachine::getItilDefaultRequesterTransitions();
        $customReq[TicketStatus::RESOLVED->value] = [TicketStatus::CLOSED->value]; // IN_PROGRESS entfernt!
        $stateMachine->saveConfiguration(new TicketStateMachineConfigDto(
            mode: StateMachineMode::CUSTOM,
            staffTransitions: TicketStateMachine::getItilDefaultStaffTransitions(),
            requesterTransitions: $customReq,
        ), actorUserId: 1);

        $ticketRepo->tickets[603] = $this->makeTicket(603, TicketType::INCIDENT, TicketStatus::RESOLVED, $resolvedAt);
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId:   603,
            authorId:   10,
            authorRole: UserRole::REQUESTER,
            body:       'Antwort trotz gesperrtem Melder-Übergang.',
            isInternal: false,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'UnitTest',
        ));
        $this->assertTrue($ticketRepo->tickets[603]->status === TicketStatus::RESOLVED, 'Bei gesperrtem Melder-Übergang Gelöst -> In Bearbeitung darf keine Auto-Wiedereröffnung erfolgen');
    }

    private function testListenersWebhookPayloadAndNoDuplicateStatusMail(): void
    {
        $pdo = new InMemoryAutoClosePdoF112();
        $slaRepo = new InMemorySlaRepoF112($pdo);
        $userRepo = new InMemoryUserRepoF112($pdo);
        $userRepo->users[10] = $this->makeUser(10, UserRole::REQUESTER, 'requester');

        $mailListener = new QueueNotificationMailListener($slaRepo, $userRepo);

        $ticket = $this->makeTicket(701, TicketType::INCIDENT, TicketStatus::CLOSED, new DateTimeImmutable('2026-12-01 08:00:00', new DateTimeZone('UTC')));
        $autoCloseEvent = new TicketStatusChangedEvent(
            ticket:         $ticket,
            previousStatus: TicketStatus::RESOLVED,
            newStatus:      TicketStatus::CLOSED,
            actorUserId:    null,
            comment:        'Automatisch geschlossen.',
            occurredAt:     new DateTimeImmutable('2026-12-08 08:00:00', new DateTimeZone('UTC')),
            isAutoClose:    true,
        );

        $mailListener->handle($autoCloseEvent);
        $this->assertTrue(count($slaRepo->mails) === 0, 'QueueNotificationMailListener darf bei isAutoClose=true keine generische ticket.status_changed Mail senden');

        $capturedWebhooks = [];
        $webhookRepo = new class($pdo, $capturedWebhooks) extends \App\Repositories\WebhookRepository {
            /** @var list<array{event: string, payload: array<string, mixed>}> */
            public array $captured;
            public function __construct(PDO $pdo, array &$captured)
            {
                parent::__construct($pdo);
                $this->captured = &$captured;
            }
            public function findActiveSubscriptionsForEvent(string $eventName, ?int $serviceCenterId = null): array
            {
                return [
                    new \App\Models\WebhookSubscription(
                        id:                    1,
                        name:                  'Test Hook',
                        targetUrl:             'https://hooks.example.org/test',
                        httpMethod:            'POST',
                        secretToken:           null,
                        subscribedEvents:      [$eventName],
                        filterServiceCenterId: null,
                        payloadFormat:         \App\Enums\WebhookPayloadFormat::GENERIC_JSON,
                        isActive:              true,
                        createdAt:             new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')),
                    ),
                ];
            }
            public function enqueue(int $subscriptionId, string $eventName, string $payloadJson, DateTimeImmutable $scheduledAt): int
            {
                $decoded = json_decode($payloadJson, true);
                $this->captured[] = ['event' => $eventName, 'payload' => is_array($decoded) ? $decoded : []];
                return count($this->captured);
            }
        };
        $clock = new MutableClockF112(new DateTimeImmutable('2026-12-08 08:00:00', new DateTimeZone('UTC')));
        $webhookService = new WebhookQueueService($webhookRepo, $clock);
        $webhookListener = new QueueWebhookEventListener($webhookService);
        $webhookListener->handle($autoCloseEvent);
        $this->assertTrue(count($capturedWebhooks) === 1, 'Webhook muss bei Auto-Close gefeuert werden');
        $this->assertTrue(($capturedWebhooks[0]['payload']['data']['auto_closed'] ?? false) === true, 'Webhook-Payload muss auto_closed=true enthalten');

        // CSAT-Listener überspringt RESOLVED -> CLOSED bereits (kein Doppel-CSAT)
        $csatSettingsCalled = false;
        $csatRepo = new class($pdo, $csatSettingsCalled) extends \App\Repositories\CsatRepository {
            public bool $called;
            public function __construct(PDO $pdo, bool &$called)
            {
                parent::__construct($pdo);
                $this->called = &$called;
            }
            public function getCsatSettings(): \App\DTOs\Csat\CsatConfigurationDto
            {
                $this->called = true;
                return new \App\DTOs\Csat\CsatConfigurationDto(true, 7, 14, 100);
            }
        };
        $csatService = new CsatService(
            pdo:                      $pdo,
            csatRepository:           $csatRepo,
            serviceCenterRepository:  new InMemoryServiceCenterRepoF112($pdo),
            serviceCatalogRepository: new \App\Repositories\ServiceCatalogRepository($pdo),
            userRepository:           $userRepo,
            slaRepository:            $slaRepo,
            auditLogger:              new AuditLoggerService(new InMemoryAuditLogRepoF112($pdo), $clock),
            clock:                    $clock,
        );
        $csatListener = new QueueCsatFeedbackListener($csatService);
        $csatListener->handle($autoCloseEvent);
        $this->assertFalse($csatSettingsCalled, 'CSAT-Listener darf bei RESOLVED -> CLOSED keinen doppelten Feedback-Loop auslösen');
    }

    private function testEnumsNotificationDefaultsAndMigrationsParity(): void
    {
        foreach ([SystemEmailTemplate::TICKET_AUTO_CLOSE_WARNING, SystemEmailTemplate::TICKET_AUTO_CLOSED] as $tpl) {
            $this->assertTrue($tpl->categoryKey() === 'ticketing', "{$tpl->value} muss Kategorie ticketing haben");
            $this->assertTrue($tpl->requiredModule() === SystemModule::TICKETING, "{$tpl->value} muss Modul TICKETING haben");
            $this->assertTrue($tpl->supportsServiceCenterOverride(), "{$tpl->value} muss Service-Center-Overrides unterstützen");
            $this->assertTrue(count($tpl->placeholders('de')) >= 6, "{$tpl->value} muss Platzhalter definieren");
            $this->assertTrue(trim($tpl->defaultSubject('de')) !== '', "{$tpl->value} benötigt deutschen Betreff");
            $this->assertTrue(trim($tpl->defaultSubject('en')) !== '', "{$tpl->value} benötigt englischen Betreff");
            $this->assertTrue(trim($tpl->defaultBody('de')) !== '', "{$tpl->value} benötigt deutschen Text");
            $this->assertTrue(trim($tpl->defaultBody('en')) !== '', "{$tpl->value} benötigt englischen Text");
        }

        $prefPdo = new InMemoryAutoClosePdoF112();
        $prefService = new NotificationPreferenceService(
            new \App\Repositories\NotificationPreferenceRepository($prefPdo),
            new InMemoryUserRepoF112($prefPdo),
            new InMemoryAuditLogRepoF112($prefPdo),
            $prefPdo,
        );
        $myWork = $prefService->getPresetMap(NotificationPreset::MY_WORK);
        foreach ([NotificationEvent::TICKET_AUTO_CLOSE_WARNING, NotificationEvent::TICKET_AUTO_CLOSED] as $ev) {
            $this->assertTrue($ev->categoryKey() === 'ticketing', "{$ev->value} muss Kategorie ticketing haben");
            $this->assertTrue($ev->requiredModule() === SystemModule::TICKETING, "{$ev->value} muss Modul TICKETING haben");
            $this->assertTrue(($myWork[$ev->value] ?? false) === true, "{$ev->value} muss im Preset MY_WORK aktiv sein");
            $this->assertTrue($prefService->getDefaultPreferenceForRole('requester', $ev->value), "{$ev->value} muss für Requester standardmäßig aktiv sein");
            $this->assertTrue($prefService->isEventRelevantForUser($ev, 'requester'), "{$ev->value} muss für Requester relevant sein");
        }

        $root = dirname(__DIR__, 2);
        $mysqlMain   = $root . '/database/migrations/094_add_ticket_auto_close.sql';
        $mysqlMirror = $root . '/database/migrations/mysql/094_add_ticket_auto_close.sql';
        $pgsqlMig    = $root . '/database/migrations/pgsql/094_add_ticket_auto_close.sql';
        $sqlsrvMig   = $root . '/database/migrations/sqlsrv/094_add_ticket_auto_close.sql';

        foreach ([$mysqlMain, $mysqlMirror, $pgsqlMig, $sqlsrvMig] as $migPath) {
            $this->assertTrue(is_file($migPath), "Migration fehlt: {$migPath}");
            $sql = (string) file_get_contents($migPath);
            $this->assertTrue(str_contains($sql, 'auto_close_warning_sent_at'), "auto_close_warning_sent_at fehlt in {$migPath}");
            $this->assertTrue(str_contains($sql, 'auto_close_exempt'), "auto_close_exempt fehlt in {$migPath}");
            $this->assertTrue(str_contains($sql, 'author_id'), "ticket_comments.author_id fehlt in {$migPath}");
            $this->assertTrue(str_contains($sql, 'ticket.auto_close.enabled'), "Default-Seed fehlt in {$migPath}");
            $this->assertTrue(str_contains($sql, 'ticket.auto_close.close_after_days'), "Default-Seed close_after_days fehlt in {$migPath}");
        }
        $this->assertTrue(
            file_get_contents($mysqlMain) === file_get_contents($mysqlMirror),
            'MySQL-Migration und mysql/-Spiegel müssen identisch sein'
        );

        $this->assertTrue(is_file($root . '/cli/cron_ticket_auto_close.php'), 'CLI-Worker cli/cron_ticket_auto_close.php muss existieren');
        $workerPhp = (string) file_get_contents($root . '/bin/worker.php');
        $this->assertTrue(str_contains($workerPhp, 'cron_ticket_auto_close.php'), 'bin/worker.php muss cron_ticket_auto_close.php enthalten');
        $this->assertTrue(str_contains($workerPhp, 'ticket:auto-close'), 'bin/worker.php muss Subkommando ticket:auto-close enthalten');
    }

    /**
     * @return array{
     *     pdo: InMemoryAutoClosePdoF112,
     *     clock: MutableClockF112,
     *     ticketRepo: InMemoryTicketRepoF112,
     *     slaRepo: InMemorySlaRepoF112,
     *     userRepo: InMemoryUserRepoF112,
     *     scRepo: InMemoryServiceCenterRepoF112,
     *     auditRepo: InMemoryAuditLogRepoF112,
     *     service: TicketAutoCloseService
     * }
     */
    private function createEnv(string $nowUtcStr): array
    {
        $pdo       = new InMemoryAutoClosePdoF112();
        $clock     = new MutableClockF112(new DateTimeImmutable($nowUtcStr, new DateTimeZone('UTC')));
        $ticketRepo = new InMemoryTicketRepoF112($pdo);
        $slaRepo   = new InMemorySlaRepoF112($pdo);
        $userRepo  = new InMemoryUserRepoF112($pdo);
        $scRepo    = new InMemoryServiceCenterRepoF112($pdo);
        $auditRepo = new InMemoryAuditLogRepoF112($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $dispatcher  = new EventDispatcher();
        $dispatcher->listen(TicketStatusChangedEvent::class, new QueueNotificationMailListener($slaRepo, $userRepo));

        $userRepo->users[10] = $this->makeUser(10, UserRole::REQUESTER, 'requester');

        $service = new TicketAutoCloseService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            slaRepository:           $slaRepo,
            userRepository:          $userRepo,
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            approvalWorkflowService: null,
            serviceCenterRepository: $scRepo,
        );

        return [
            'pdo'        => $pdo,
            'clock'      => $clock,
            'ticketRepo' => $ticketRepo,
            'slaRepo'    => $slaRepo,
            'userRepo'   => $userRepo,
            'scRepo'     => $scRepo,
            'auditRepo'  => $auditRepo,
            'service'    => $service,
        ];
    }

    private function makeTicket(
        int $id,
        TicketType $type,
        TicketStatus $status,
        ?DateTimeImmutable $resolvedAt,
        ?DateTimeImmutable $autoCloseWarningSentAt = null,
        bool $autoCloseExempt = false,
        int $serviceCenterId = 1,
    ): Ticket {
        $created = new DateTimeImmutable('2026-11-01 08:00:00', new DateTimeZone('UTC'));
        return new Ticket(
            id:                     $id,
            ticketNumber:           sprintf('%s#2026-11-01-%04d', $type->prefix(), $id),
            type:                   $type,
            catalogItemId:          null,
            catalogItemName:        null,
            requesterId:            10,
            requesterName:          'Max Mustermann',
            requesterDepartment:    'Vertrieb',
            assignedAgentId:        20,
            assignedAgentName:      'Anna Agent',
            masterTicketId:         null,
            title:                  'Testticket #' . $id,
            description:            'Testbeschreibung',
            category:               'Allgemein',
            status:                 $status,
            impact:                 Impact::LOW,
            urgency:                Urgency::MEDIUM,
            priority:               Priority::P3_MEDIUM,
            customFields:           null,
            resolutionSummary:      'Erfolgreich behoben und getestet.',
            version:                1,
            resolvedAt:             $resolvedAt,
            closedAt:               null,
            createdAt:              $created,
            updatedAt:              $resolvedAt ?? $created,
            serviceCenterId:        $serviceCenterId,
            serviceCenterName:      'IT',
            requesterEmail:         'max@example.org',
            autoCloseWarningSentAt: $autoCloseWarningSentAt,
            autoCloseExempt:        $autoCloseExempt,
        );
    }

    private function makeUser(int $id, UserRole $role, string $roleSlug): User
    {
        $ts = new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC'));
        return new User(
            id:                  $id,
            roleId:              $id,
            role:                $role,
            roleName:            ucfirst($roleSlug),
            username:            'user_' . $id,
            email:               'user' . $id . '@example.org',
            passwordHash:        'hash',
            firstName:           'Vorname' . $id,
            lastName:            'Nachname' . $id,
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $ts,
            updatedAt:           $ts,
            roleSlug:            $roleSlug,
        );
    }

    /**
     * @param class-string<\Throwable> $expectedClass
     */
    private function assertThrows(string $expectedClass, callable $fn, string $message): void
    {
        $thrown = false;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $expectedClass) {
                $thrown = true;
            } else {
                throw new RuntimeException("Unerwartete Exception (" . $e::class . "): {$e->getMessage()} – erwartet {$expectedClass} ({$message})");
            }
        }
        $this->assertTrue($thrown, $message);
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new TicketAutoCloseTest())->runAll();
}
