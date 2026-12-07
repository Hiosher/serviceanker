<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveNotificationPreferencesDto;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\MailAccount;
use App\Models\MailIngestLog;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailMonitorRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\UserRepository;
use App\Services\ImapIngestService;
use App\Services\MailMonitorService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\NotificationPreferenceService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für F-065: Entkopplung der E-Mail-Verarbeitung vom Modul Ticketing.
 */
final class MailTicketingDecouplingTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testMailNavigationVisibleWhenTicketingDisabled();
        $this->testImapPollAccountBlockedWhenTicketingDisabled();
        $this->testReprocessSuppressedMailBlockedWhenTicketingDisabled();
        $this->testNotificationEventRequiredModules();
        $this->testNotificationPreferencesFilterAndPreserveDisabledModules();
        $this->testAdminMailViewsDisableIngestActionsWhenTicketingDisabled();

        echo "[OK] MailTicketingDecouplingTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function createFakePdo(): PDO
    {
        return new class() extends PDO {
            private bool $inTx = false;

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
        };
    }

    private function testMailNavigationVisibleWhenTicketingDisabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        try {
            $adminNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => $perm === 'mail.manage'
            );
            $groups = $adminNav->buildForContext(new NavigationContextDto('/admin/mail', '', 'teamlead', 2));
            $hrefs  = [];
            foreach ($groups as $g) {
                foreach ($g->items as $item) {
                    $hrefs[] = $item->href;
                }
            }

            $this->assert(in_array('/admin/mail', $hrefs, true), '/admin/mail bleibt bei deaktiviertem Ticketing in der Navigation sichtbar.');

            $noMailNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => $perm === 'user.view'
            );
            $groupsNoMail = $noMailNav->buildForContext(new NavigationContextDto('/', '', 'teamlead', 3));
            $hrefsNoMail  = [];
            foreach ($groupsNoMail as $g) {
                foreach ($g->items as $item) {
                    $hrefsNoMail[] = $item->href;
                }
            }

            $this->assert(!in_array('/admin/mail', $hrefsNoMail, true), '/admin/mail bleibt ohne Mail-Berechtigung ausgeblendet.');
        } finally {
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'], $_ENV['MODULE_APP_PROCUREMENT_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testImapPollAccountBlockedWhenTicketingDisabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        try {
            $pdo = $this->createFakePdo();
            $ref = new ReflectionClass(ImapIngestService::class);
            /** @var ImapIngestService $service */
            $service = $ref->newInstanceWithoutConstructor();
            $prop    = $ref->getProperty('moduleService');
            $prop->setAccessible(true);
            $prop->setValue($service, new ModuleManagementService($pdo));

            $now     = new DateTimeImmutable('2026-11-26 00:00:00');
            $account = new MailAccount(
                id: 1,
                name: 'Support',
                emailAddress: 'support@example.test',
                fromName: 'Support',
                providerType: MailProviderType::IMAP_SMTP,
                targetServiceCenterId: 1,
                defaultCategory: 'Allgemein',
                tenantId: null,
                clientId: null,
                clientSecretEncrypted: null,
                graphMailboxUpn: null,
                graphFolder: 'Inbox',
                graphPostAction: MailPostProcessAction::MARK_READ,
                graphArchiveFolder: null,
                cachedAccessTokenEncrypted: null,
                tokenExpiresAt: null,
                imapHost: 'imap.example.test',
                imapPort: 993,
                imapEncryption: 'ssl',
                imapUsername: 'support',
                imapPasswordEncrypted: null,
                smtpHost: 'smtp.example.test',
                smtpPort: 587,
                smtpEncryption: 'tls',
                smtpUsername: 'support',
                smtpPasswordEncrypted: null,
                isIngestEnabled: true,
                isOutboundEnabled: true,
                isDefaultOutbound: true,
                importAttachments: true,
                lastPolledAt: null,
                lastPollStatus: null,
                lastPollMessage: null,
                createdAt: $now,
                updatedAt: $now,
            );

            $thrown = false;
            try {
                $service->pollAccount($account);
            } catch (ValidationException $e) {
                $thrown = true;
                $this->assert(str_contains($e->getMessage(), 'Ticketing'), 'Fehlermeldung nennt deaktiviertes Ticketing-Modul.');
            }

            $this->assert($thrown, 'ImapIngestService::pollAccount() wirft ValidationException bei deaktiviertem Ticketing.');
        } finally {
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'], $_ENV['MODULE_APP_PROCUREMENT_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testReprocessSuppressedMailBlockedWhenTicketingDisabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        try {
            $pdo = $this->createFakePdo();
            $ref = new ReflectionClass(MailMonitorService::class);
            /** @var MailMonitorService $service */
            $service = $ref->newInstanceWithoutConstructor();

            $mockMonitorRepo = new class($pdo) extends MailMonitorRepository {
                public function __construct(PDO $pdo)
                {
                    parent::__construct($pdo);
                }

                public function findIngestLogById(int $id): ?MailIngestLog
                {
                    return new MailIngestLog(
                        id: $id,
                        messageId: '<msg@example.test>',
                        inReplyTo: null,
                        senderEmail: 'user@example.test',
                        subject: 'Test',
                        ticketId: null,
                        actionTaken: 'suppressed_loop',
                        suppressionReason: 'auto_reply',
                        processedAt: new DateTimeImmutable('2026-11-26 00:00:00'),
                        serviceCenterId: 1,
                    );
                }
            };

            $pMonitor = $ref->getProperty('monitorRepository');
            $pMonitor->setAccessible(true);
            $pMonitor->setValue($service, $mockMonitorRepo);

            $pMod = $ref->getProperty('moduleService');
            $pMod->setAccessible(true);
            $pMod->setValue($service, new ModuleManagementService($pdo));

            $pPdo = $ref->getProperty('pdo');
            $pPdo->setAccessible(true);
            $pPdo->setValue($service, $pdo);

            $thrown = false;
            try {
                $service->reprocessSuppressedMail(logId: 42, actingUserId: 1);
            } catch (ValidationException $e) {
                $thrown = true;
                $this->assert(str_contains($e->getMessage(), 'Ticketing'), 'Reprocess-Fehlermeldung verweist auf Ticketing.');
            }

            $this->assert($thrown, 'MailMonitorService::reprocessSuppressedMail() blockiert bei deaktiviertem Ticketing.');
        } finally {
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'], $_ENV['MODULE_APP_PROCUREMENT_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testNotificationEventRequiredModules(): void
    {
        $this->assert(NotificationEvent::TICKET_ASSIGNED->requiredModule() === SystemModule::TICKETING, 'TICKET_ASSIGNED gehört zu TICKETING.');
        $this->assert(NotificationEvent::SLA_BREACHED->requiredModule() === SystemModule::TICKETING, 'SLA_BREACHED gehört zu TICKETING.');
        $this->assert(NotificationEvent::CHANGE_CAB_REVIEW->requiredModule() === SystemModule::CHANGE_MANAGEMENT, 'CHANGE_CAB_REVIEW gehört zu CHANGE_MANAGEMENT.');
        $this->assert(NotificationEvent::MAJOR_INCIDENT_BROADCAST->requiredModule() === SystemModule::MAJOR_INCIDENTS, 'MAJOR_INCIDENT_BROADCAST gehört zu MAJOR_INCIDENTS.');
        $this->assert(NotificationEvent::CONTRACT_CANCELLATION_WARNING->requiredModule() === SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT, 'CONTRACT_CANCELLATION_WARNING gehört zu CONTRACT_AND_LICENSE_MANAGEMENT.');
        $this->assert(NotificationEvent::PROCUREMENT_GATE_ASSIGNED->requiredModule() === SystemModule::APP_PROCUREMENT, 'PROCUREMENT_GATE_ASSIGNED gehört zu APP_PROCUREMENT.');
        $this->assert(NotificationEvent::APPROVAL_REQUESTED->requiredModule() === null, 'APPROVAL_REQUESTED ist modulübergreifend.');
        $this->assert(NotificationEvent::AUTH_PASSWORD_RESET->requiredModule() === null, 'AUTH_PASSWORD_RESET ist Pflicht-Kernfunktion.');
    }

    private function testNotificationPreferencesFilterAndPreserveDisabledModules(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED']         = 'false';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED']   = 'true';
        ModuleManagementService::clearCache();

        try {
            $pdo = $this->createFakePdo();

            $stored = [
                NotificationEvent::TICKET_ASSIGNED->value     => true,
                NotificationEvent::CHANGE_CAB_REVIEW->value   => true,
                NotificationEvent::APPROVAL_REQUESTED->value  => true,
                NotificationEvent::AUTH_PASSWORD_RESET->value => true,
            ];

            $prefRepo = new class($pdo, $stored) extends NotificationPreferenceRepository {
                /** @var array<string, bool> */
                public array $data;

                /** @param array<string, bool> $initial */
                public function __construct(PDO $pdo, array $initial)
                {
                    parent::__construct($pdo);
                    $this->data = $initial;
                }

                public function findByUserId(int $userId): array
                {
                    return $this->data;
                }

                public function savePreferences(int $userId, array $preferences): void
                {
                    $this->data = $preferences;
                }
            };

            $userRepo = new class($pdo) extends UserRepository {
                public function __construct(PDO $pdo)
                {
                    parent::__construct($pdo);
                }

                public function findById(int $id): ?User
                {
                    $now = new DateTimeImmutable('2026-11-26 00:00:00');
                    return new User(
                        id: $id,
                        roleId: 1,
                        role: UserRole::ADMIN,
                        roleName: 'Admin',
                        username: 'tester',
                        email: 'tester@example.test',
                        passwordHash: 'hash',
                        firstName: 'Test',
                        lastName: 'User',
                        department: null,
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
                }
            };

            $auditRepo = new class($pdo) extends AuditLogRepository {
                public function __construct(PDO $pdo)
                {
                    parent::__construct($pdo);
                }

                public function record(RecordAuditLogDto $dto, ?DateTimeImmutable $createdAt = null): int
                {
                    return 1;
                }
            };

            $service = new NotificationPreferenceService(
                preferenceRepository: $prefRepo,
                userRepository:       $userRepo,
                auditLogRepository:   $auditRepo,
                pdo:                  $pdo,
                moduleService:        new ModuleManagementService($pdo),
            );

            $prefsDto = $service->getPreferencesForUser(1);
            $this->assert(!isset($prefsDto->items[NotificationEvent::TICKET_ASSIGNED->value]), 'Deaktiviertes Ticketing-Event wird ausgeblendet.');
            $this->assert(!isset($prefsDto->items[NotificationEvent::CHANGE_CAB_REVIEW->value]), 'Deaktiviertes Change-Event wird ausgeblendet.');
            $this->assert(isset($prefsDto->items[NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value]), 'Aktives Procurement-Event bleibt sichtbar.');
            $this->assert(isset($prefsDto->items[NotificationEvent::APPROVAL_REQUESTED->value]), 'Modulübergreifendes Approval-Event bleibt sichtbar.');
            $this->assert(isset($prefsDto->items[NotificationEvent::AUTH_PASSWORD_RESET->value]), 'Pflicht-Event bleibt sichtbar.');

            $service->savePreferences(new SaveNotificationPreferencesDto(
                userId:      1,
                preferences: [
                    NotificationEvent::APPROVAL_REQUESTED->value => false,
                ],
                preset:      NotificationPreset::CUSTOM,
                actorUserId: 1,
                ipAddress:   '127.0.0.1',
                userAgent:   'Test',
            ));

            $this->assert(($prefRepo->data[NotificationEvent::TICKET_ASSIGNED->value] ?? false) === true, 'Gespeicherte Ticketing-Präferenz bleibt beim Speichern erhalten.');
            $this->assert(($prefRepo->data[NotificationEvent::CHANGE_CAB_REVIEW->value] ?? false) === true, 'Gespeicherte Change-Präferenz bleibt beim Speichern erhalten.');
            $this->assert(($prefRepo->data[NotificationEvent::APPROVAL_REQUESTED->value] ?? true) === false, 'Aktive Präferenz wurde korrekt aktualisiert.');
            $this->assert(($prefRepo->data[NotificationEvent::AUTH_PASSWORD_RESET->value] ?? false) === true, 'Pflicht-Event bleibt true.');
        } finally {
            unset(
                $_ENV['MODULE_TICKETING_ENABLED'],
                $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'],
                $_ENV['MODULE_APP_PROCUREMENT_ENABLED']
            );
            ModuleManagementService::clearCache();
        }
    }

    private function testAdminMailViewsDisableIngestActionsWhenTicketingDisabled(): void
    {
        $rootDir       = dirname(__DIR__, 2);
        $mailView      = (string) file_get_contents($rootDir . '/views/admin/mail/index.php');
        $accountsView  = (string) file_get_contents($rootDir . '/views/admin/mail_accounts/index.php');

        $this->assert(str_contains($mailView, "btn-poll-now") && str_contains($mailView, "!\$ingestEnabled ? ' disabled' : ''"), 'views/admin/mail/index.php deaktiviert btn-poll-now wenn kein empfangsfähiges Modul aktiv ist.');
        $reprocessDisabledDe = \App\Core\Translator::trans('emails.admin.queue.reprocess_title_disabled', [], 'de');
        $this->assert(
            str_contains($mailView, 'action-reprocess-ingest')
            && str_contains($mailView, 'emails.admin.queue.reprocess_title_disabled')
            && str_contains($reprocessDisabledDe, 'Ticket-Freigabe pausiert'),
            'views/admin/mail/index.php deaktiviert action-reprocess-ingest bei inaktivem Ticketing.'
        );
        $this->assert(str_contains($accountsView, "btn-poll-now") && str_contains($accountsView, "!\$ingestEnabled ? ' disabled' : ''"), 'views/admin/mail_accounts/index.php deaktiviert btn-poll-now wenn kein empfangsfähiges Modul aktiv ist.');
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new MailTicketingDecouplingTest())->runAll();
}
