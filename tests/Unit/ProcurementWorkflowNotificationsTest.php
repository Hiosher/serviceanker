<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\EventDispatcher;
use App\Core\SystemClock;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\UserRole;
use App\Events\Listeners\QueueProcurementNotificationMailListener;
use App\Events\ProcurementClarificationAnsweredEvent;
use App\Events\ProcurementClarificationRequestedEvent;
use App\Events\ProcurementCompletedEvent;
use App\Events\ProcurementGateAssignedEvent;
use App\Events\ProcurementRejectedEvent;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\User;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\NotificationPreferenceService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-048: Anwendungsbeschaffung E-Mail-Benachrichtigungsworkflow.
 */
final class ProcurementWorkflowNotificationsTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testNotificationEventsAndCategory();
        $this->testNotificationPresetsAndRoleDefaults();
        $this->testBlueprintNotificationRecipientsDtoAndModel();
        $this->testEventDispatcherRegistration();
        $this->testGateAssignedMailQueueing();
        $this->testClarificationMailQueueing();
        $this->testCompletedAndRejectedMailQueueing();

        echo "[OK] ProcurementWorkflowNotificationsTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    public function testNotificationEventsAndCategory(): void
    {
        $events = [
            NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
            NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
            NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED,
            NotificationEvent::PROCUREMENT_COMPLETED,
            NotificationEvent::PROCUREMENT_REJECTED,
        ];

        foreach ($events as $event) {
            $this->assert($event->categoryKey() === 'procurement', "Event {$event->value} must have category 'procurement'");
            $this->assert($event->categoryLabel() === 'Anwendungsbeschaffung & Onboarding', "Event {$event->value} category label must match");
            $this->assert(!empty($event->label()), "Event {$event->value} must have a label");
            $this->assert(!empty($event->description()), "Event {$event->value} must have a description");
            $this->assert(!$event->isMandatory(), "Event {$event->value} should not be mandatory");
        }
    }

    public function testNotificationPresetsAndRoleDefaults(): void
    {
        $pdo = $this->createMockPdo();
        $service = new NotificationPreferenceService(
            new NotificationPreferenceRepository($pdo),
            new UserRepository($pdo),
            new \App\Repositories\AuditLogRepository($pdo),
            $pdo
        );

        // Presets
        $urgentMap = $service->getPresetMap(NotificationPreset::URGENT_ONLY);
        $this->assert($urgentMap[NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value] === true, 'Gate assigned must be in URGENT_ONLY');
        $this->assert($urgentMap[NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED->value] === true, 'Clarification requested must be in URGENT_ONLY');
        $this->assert($urgentMap[NotificationEvent::PROCUREMENT_COMPLETED->value] === false, 'Completed should not be in URGENT_ONLY');

        $myWorkMap = $service->getPresetMap(NotificationPreset::MY_WORK);
        $this->assert($myWorkMap[NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value] === true, 'Gate assigned must be in MY_WORK');
        $this->assert($myWorkMap[NotificationEvent::PROCUREMENT_COMPLETED->value] === true, 'Completed must be in MY_WORK');
        $this->assert($myWorkMap[NotificationEvent::PROCUREMENT_REJECTED->value] === true, 'Rejected must be in MY_WORK');

        $noneMap = $service->getPresetMap(NotificationPreset::NONE);
        $this->assert($noneMap[NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value] === false, 'Gate assigned must be false in NONE');

        // Role defaults
        $this->assert($service->getDefaultPreferenceForRole('agent', NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value) === true, 'Agent default: gate assigned');
        $this->assert($service->getDefaultPreferenceForRole('revisor', NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value) === true, 'Revisor default: gate assigned');
        $this->assert($service->getDefaultPreferenceForRole('admin', NotificationEvent::PROCUREMENT_COMPLETED->value) === true, 'Admin default: completed');
        $this->assert($service->getDefaultPreferenceForRole('requester', NotificationEvent::PROCUREMENT_COMPLETED->value) === true, 'Requester default: completed');
        $this->assert($service->getDefaultPreferenceForRole('requester', NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED->value) === true, 'Requester default: clarification');
        $this->assert($service->getDefaultPreferenceForRole('requester', NotificationEvent::PROCUREMENT_GATE_ASSIGNED->value) === false, 'Requester default: gate assigned should be false');
    }

    public function testBlueprintNotificationRecipientsDtoAndModel(): void
    {
        $dto = new SaveProcurementBlueprintDto(
            id:                     1,
            name:                   'Test SaaS',
            slug:                   'test-saas',
            description:            'Test Beschaffung',
            icon:                   'cloud',
            intakeFormSchema:       [],
            stagesDefinition:       [],
            pdfConfig:              [],
            defaultServiceCenterId: null,
            isActive:               true,
            completionRecipients:   ['einkauf@example.com'],
            defaultCiType:          'software',
            governanceFormSchema:   [],
            notificationRecipients: ['einkauf@example.com', 'controlling@example.com'],
        );

        $this->assert(count($dto->notificationRecipients) === 2, 'DTO should store notification recipients');

        $blueprint = new AppProcurementBlueprint(
            id:                     1,
            name:                   'Test SaaS',
            slug:                   'test-saas',
            description:            'Test',
            icon:                   'cloud',
            intakeFormSchema:       [],
            stagesDefinition:       [],
            pdfConfig:              [],
            defaultServiceCenterId: null,
            isActive:               true,
            createdByUserId:        1,
            createdAt:              new DateTimeImmutable(),
            updatedAt:              new DateTimeImmutable(),
            serviceCenterName:      null,
            defaultCiType:          'software',
            governanceFormSchema:   [],
            notificationRecipients: ['einkauf@example.com'],
        );

        $this->assert(count($blueprint->notificationRecipients) === 1, 'Blueprint should hold notificationRecipients');
        $this->assert($blueprint->notificationRecipients[0] === 'einkauf@example.com', 'Recipient email should match');
    }

    public function testEventDispatcherRegistration(): void
    {
        $container = new Container();
        $dispatcher = EventDispatcher::createWithDefaultListeners($container);

        $listenersAssigned = $dispatcher->getListenersForEvent(ProcurementGateAssignedEvent::class);
        $this->assert(in_array(QueueProcurementNotificationMailListener::class, $listenersAssigned, true), 'GateAssigned listener must be registered');

        $listenersClarReq = $dispatcher->getListenersForEvent(ProcurementClarificationRequestedEvent::class);
        $this->assert(in_array(QueueProcurementNotificationMailListener::class, $listenersClarReq, true), 'ClarificationRequested listener must be registered');

        $listenersClarAns = $dispatcher->getListenersForEvent(ProcurementClarificationAnsweredEvent::class);
        $this->assert(in_array(QueueProcurementNotificationMailListener::class, $listenersClarAns, true), 'ClarificationAnswered listener must be registered');

        $listenersComp = $dispatcher->getListenersForEvent(ProcurementCompletedEvent::class);
        $this->assert(in_array(QueueProcurementNotificationMailListener::class, $listenersComp, true), 'Completed listener must be registered');

        $listenersRej = $dispatcher->getListenersForEvent(ProcurementRejectedEvent::class);
        $this->assert(in_array(QueueProcurementNotificationMailListener::class, $listenersRej, true), 'Rejected listener must be registered');
    }

    public function testGateAssignedMailQueueing(): void
    {
        $enqueuedMails = [];
        $slaRepo = $this->createMockSlaRepository($enqueuedMails);
        $userRepo = $this->createMockUserRepository();
        $pdo = $this->createMockPdo();

        $listener = new QueueProcurementNotificationMailListener($slaRepo, $userRepo, $pdo);

        $procurement = $this->createDummyProcurement();
        $gate = $this->createDummyGate('user', '10');

        $event = new ProcurementGateAssignedEvent($procurement, $gate, new DateTimeImmutable());
        $listener->handle($event);

        $this->assert(count($enqueuedMails) === 1, 'Exactly 1 mail should be enqueued for gate assigned');
        $this->assert($enqueuedMails[0]->recipientEmail === 'assigned@example.com', 'Recipient should match assigned user');
        $this->assert(str_contains($enqueuedMails[0]->subject, 'Prüf-Gate zugewiesen'), 'Subject should contain title');
        $this->assert(str_contains($enqueuedMails[0]->bodyText, 'gate-100'), 'Body should contain deep-link with gate anchor');
        $this->assert($enqueuedMails[0]->eventName === 'procurement.gate_assigned', 'Event name must match');
    }

    public function testClarificationMailQueueing(): void
    {
        $enqueuedMails = [];
        $slaRepo = $this->createMockSlaRepository($enqueuedMails);
        $userRepo = $this->createMockUserRepository();
        $pdo = $this->createMockPdo();

        $listener = new QueueProcurementNotificationMailListener($slaRepo, $userRepo, $pdo);

        $procurement = $this->createDummyProcurement();
        $gate = $this->createDummyGate('user', '10');
        $clarification = new AppProcurementClarification(
            id:                55,
            procurementId:     $procurement->id,
            gateInstanceId:    $gate->id,
            requestedByUserId: 10,
            targetUserId:      5,
            question:          'Sind die TOMs nach ISO 27001 zertifiziert?',
            dueAt:             null,
            status:            'answered',
            answer:            'Ja, Zertifikat liegt als PDF vor.',
            answeredByUserId:  5,
            answeredAt:        new DateTimeImmutable(),
            slaPauseMinutes:   0,
            createdAt:         new DateTimeImmutable(),
            updatedAt:         new DateTimeImmutable(),
            requestedByName:   'Prüfer Max',
            targetName:        'Melder Lisa',
            answeredByName:    'Melder Lisa',
        );

        // 1. Clarification requested -> informs requester
        $reqEvent = new ProcurementClarificationRequestedEvent($procurement, $gate, $clarification, new DateTimeImmutable());
        $listener->handle($reqEvent);

        $this->assert(count($enqueuedMails) === 1, '1 mail enqueued for clarification requested');
        $this->assert($enqueuedMails[0]->recipientEmail === 'requester@example.com', 'Recipient must be requester');
        $this->assert(str_contains($enqueuedMails[0]->bodyText, 'Sind die TOMs'), 'Body should contain question text');

        // 2. Clarification answered -> informs reviewer
        $ansEvent = new ProcurementClarificationAnsweredEvent($procurement, $gate, $clarification, new DateTimeImmutable());
        $listener->handle($ansEvent);

        $this->assert(count($enqueuedMails) === 2, '2 mails enqueued in total');
        $this->assert($enqueuedMails[1]->recipientEmail === 'assigned@example.com', 'Recipient must be reviewer');
        $this->assert(str_contains($enqueuedMails[1]->bodyText, 'Ja, Zertifikat liegt'), 'Body should contain answer text');
    }

    public function testCompletedAndRejectedMailQueueing(): void
    {
        $enqueuedMails = [];
        $slaRepo = $this->createMockSlaRepository($enqueuedMails);
        $userRepo = $this->createMockUserRepository();
        $pdo = $this->createMockPdo();

        $listener = new QueueProcurementNotificationMailListener($slaRepo, $userRepo, $pdo);

        $procurement = $this->createDummyProcurement();

        // 1. Completed
        $compEvent = new ProcurementCompletedEvent($procurement, new DateTimeImmutable());
        $listener->handle($compEvent);

        // Requester + 2 completionRecipients = 3 mails
        $this->assert(count($enqueuedMails) === 3, 'Should enqueue 3 mails: requester + 2 completionRecipients');
        $this->assert($enqueuedMails[0]->recipientEmail === 'requester@example.com', 'First recipient must be requester');
        $this->assert($enqueuedMails[1]->recipientEmail === 'einkauf@example.com', 'Second recipient must be completion recipient');
        $this->assert($enqueuedMails[2]->recipientEmail === 'controlling@example.com', 'Third recipient must be completion recipient');
        $this->assert(str_contains($enqueuedMails[0]->subject, 'Beschaffungsantrag freigegeben'), 'Subject should indicate approval');

        // 2. Rejected
        $enqueuedMails = [];
        $slaRepo2 = $this->createMockSlaRepository($enqueuedMails);
        $listener2 = new QueueProcurementNotificationMailListener($slaRepo2, $userRepo, $pdo);

        $rejEvent = new ProcurementRejectedEvent($procurement, 'Datenschutzauflagen nicht erfüllbar', new DateTimeImmutable());
        $listener2->handle($rejEvent);

        $this->assert(count($enqueuedMails) === 1, 'Should enqueue 1 mail for rejection');
        $this->assert($enqueuedMails[0]->recipientEmail === 'requester@example.com', 'Recipient must be requester');
        $this->assert(str_contains($enqueuedMails[0]->subject, 'abgelehnt'), 'Subject should indicate rejection');
        $this->assert(str_contains($enqueuedMails[0]->bodyText, 'Datenschutzauflagen nicht erfüllbar'), 'Body should contain rejection reason');
    }

    private function createDummyProcurement(): AppProcurementRequest
    {
        return new AppProcurementRequest(
            id:                     42,
            requestNumber:          'APP#2026-11-09-0042',
            blueprintId:            1,
            title:                  'CloudAnalytics Pro Beschaffung',
            applicationName:        'CloudAnalytics Pro',
            vendorName:             'Acme Corp',
            targetVersion:          '2.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'stage_1_review',
            requesterUserId:        5,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             'IT-101',
            estimatedUsersCount:    50,
            estimatedOneTimeCost:   1000.0,
            estimatedAnnualCost:    5000.0,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: 'Nur mit 2FA betreiben',
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable(),
            completedAt:            null,
            createdAt:              new DateTimeImmutable(),
            updatedAt:              new DateTimeImmutable(),
            completionRecipients:   ['einkauf@example.com', 'controlling@example.com'],
            requesterName:          'Lisa Melder',
        );
    }

    private function createDummyGate(string $type, string $val): AppProcurementGateInstance
    {
        return new AppProcurementGateInstance(
            id:                     100,
            procurementId:          42,
            stageKey:               'stage_1_review',
            stageTitle:             'Phase 1: Fachprüfung',
            stageOrder:             1,
            gateKey:                'gate_security',
            gateTitle:              'Informationssicherheit (ISB)',
            gateOrder:              1,
            dependsOnGateKeys:      [],
            assigneeType:           $type,
            assigneeValue:          $val,
            status:                 ProcurementGateStatus::PENDING,
            formSchema:             [],
            formData:               [],
            conditionsText:         null,
            decisionComment:        null,
            aiAssisted:             false,
            aiSourceAttachmentIds:  [],
            decidedByUserId:        null,
            onBehalfOfUserId:       null,
            activatedAt:            new DateTimeImmutable(),
            decidedAt:              null,
            createdAt:              new DateTimeImmutable(),
            updatedAt:              new DateTimeImmutable(),
        );
    }

    private function createMockPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}
            public function inTransaction(): bool { return false; }
        };
    }

    /**
     * @param list<EnqueueMailDto> $enqueuedMails
     */
    private function createMockSlaRepository(array &$enqueuedMails): SlaRepository
    {
        $mock = new class($enqueuedMails) extends SlaRepository {
            /** @param list<EnqueueMailDto> $enqueuedMails */
            public function __construct(private array &$enqueuedMailsRef) {}

            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
            {
                $this->enqueuedMailsRef[] = $dto;
                return count($this->enqueuedMailsRef);
            }
        };

        return $mock;
    }

    private function createMockUserRepository(): UserRepository
    {
        $pdo = $this->createMockPdo();
        return new class($pdo) extends UserRepository {
            public function findById(int $id): ?User
            {
                if ($id === 5) {
                    return new User(
                        id:                  5,
                        roleId:              5,
                        role:                UserRole::REQUESTER,
                        roleName:            'Requester',
                        username:            'lisa.melder',
                        email:               'requester@example.com',
                        passwordHash:        '$argon2id$...',
                        firstName:           'Lisa',
                        lastName:            'Melder',
                        department:          'Controlling',
                        phone:               null,
                        isActive:            true,
                        isAnonymized:        false,
                        anonymizedAt:        null,
                        failedLoginAttempts: 0,
                        lockedUntil:         null,
                        lastLoginAt:         null,
                        createdAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                        updatedAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                        authSource:          'local',
                        mustChangePassword:  false,
                        totpEnabled:         false,
                    );
                }

                if ($id === 10) {
                    return new User(
                        id:                  10,
                        roleId:              4,
                        role:                UserRole::REVISOR,
                        roleName:            'Revisor',
                        username:            'max.pruefer',
                        email:               'assigned@example.com',
                        passwordHash:        '$argon2id$...',
                        firstName:           'Max',
                        lastName:            'Prüfer',
                        department:          'Compliance',
                        phone:               null,
                        isActive:            true,
                        isAnonymized:        false,
                        anonymizedAt:        null,
                        failedLoginAttempts: 0,
                        lockedUntil:         null,
                        lastLoginAt:         null,
                        createdAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                        updatedAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                        authSource:          'local',
                        mustChangePassword:  false,
                        totpEnabled:         false,
                    );
                }

                return null;
            }
        };
    }
}
