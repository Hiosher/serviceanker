<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\Session;
use App\DTOs\AddTicketCollaborationDto;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\CancelAdhocApprovalDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CompleteTicketCollaborationDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RemoveTicketCollaborationDto;
use App\DTOs\RequestAdhocApprovalDto;
use App\DTOs\TicketFilterDto;
use App\Enums\ApprovalStatus;
use App\Enums\Impact;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Events\ApprovalDecidedEvent;
use App\Events\ApprovalRequestedEvent;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\TicketCollaborationAddedEvent;
use App\Events\TicketCollaborationCompletedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Models\OrgPosition;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketApprovalVote;
use App\Models\TicketAttachment;
use App\Models\TicketCollaboration;
use App\Models\TicketComment;
use App\Models\TicketWorkflowStep;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCollaborationRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\WorkflowRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\TicketCollaborationService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

if (!class_exists('Tests\Unit\F077DummyPdo')) {
    final class F077DummyPdo extends PDO
    {
        public bool $inTx = false;
        public function __construct() {}
        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

if (!class_exists('Tests\Unit\F077Store')) {
    final class F077Store
    {
        /** @var array<int, User> */
        public array $users = [];
        /** @var array<int, list<string>> roleId => permission slugs */
        public array $rolePermissions = [];
        /** @var array<int, ServiceCenter> */
        public array $centers = [];
        /** @var array<int, list<int>> centerId => userIds */
        public array $centerMembers = [];
        /** @var array<int, CustomGroup> */
        public array $customGroups = [];
        /** @var array<int, list<int>> groupId => userIds */
        public array $customGroupMembers = [];
        /** @var array<int, OrgPosition> */
        public array $positions = [];
        /** @var array<int, list<UserPosition>> positionId => UserPosition[] */
        public array $positionUsers = [];
        /** @var array<int, list<int>> userId => deputyUserIds */
        public array $deputies = [];
        /** @var array<int, Ticket> */
        public array $tickets = [];
        /** @var array<int, list<TicketComment>> */
        public array $comments = [];
        /** @var array<int, TicketAttachment> */
        public array $attachments = [];
        /** @var array<int, TicketCollaboration> */
        public array $collaborations = [];
        /** @var array<int, TicketApproval> */
        public array $approvals = [];
        /** @var array<int, list<TicketApprovalVote>> approvalId => votes */
        public array $votes = [];
        /** @var array<int, TicketWorkflowStep> */
        public array $workflowSteps = [];
        /** @var list<array<string, mixed>> */
        public array $auditLogs = [];
        /** @var list<EnqueueMailDto> */
        public array $queuedMails = [];

        public int $nextId = 100;
    }
}

/**
 * Umfassende Unit- & Integrations-Testsuite für F-077:
 * Ticket-Kollaboration (Hinzuziehen & Zuarbeiten) und Ad-hoc-Genehmigungen (Personen, Gruppen, IRM & Quorum).
 */
final class TicketCollaborationAndAdhocApprovalsTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testMigrationsPortabilityAndTransferOrder();
        $this->testCollaborationLifecycleAllFiveTargetTypesAndMails();
        $this->testConfidentialServiceCenterDisclosureGuards();
        $this->testCollaboratorAccessRightsAndInternalOnlyComments();
        $this->testAdhocApprovalsSourcesDouble4ApAndQuorum();
        $this->testClosureLockAndAdhocCancellationAndDagIsolation();
        $this->testViewsFocusBannerRequesterPrivacyIndexAndDashboard();

        echo "✅ [OK] TicketCollaborationAndAdhocApprovalsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testMigrationsPortabilityAndTransferOrder(): void
    {
        foreach ([
            'database/migrations/074_add_ticket_collaboration_and_adhoc_approvals.sql',
            'database/migrations/mysql/074_add_ticket_collaboration_and_adhoc_approvals.sql',
            'database/migrations/pgsql/074_add_ticket_collaboration_and_adhoc_approvals.sql',
            'database/migrations/sqlsrv/074_add_ticket_collaboration_and_adhoc_approvals.sql',
        ] as $relPath) {
            $sql = (string) file_get_contents($this->rootDir . '/' . $relPath);
            $this->assert(str_contains($sql, 'ticket_collaborations'), "{$relPath} erstellt Tabelle ticket_collaborations");
            $this->assert(str_contains($sql, 'ticket_approval_votes'), "{$relPath} erstellt Tabelle ticket_approval_votes");
            $this->assert(str_contains($sql, 'is_adhoc'), "{$relPath} ergänzt is_adhoc auf ticket_approvals");
            $this->assert(str_contains($sql, 'required_approvals_count'), "{$relPath} ergänzt required_approvals_count auf ticket_approvals");
            $this->assert(str_contains($sql, 'confidential_acknowledged'), "{$relPath} ergänzt confidential_acknowledged");
        }

        $sqlsrv = (string) file_get_contents($this->rootDir . '/database/migrations/sqlsrv/074_add_ticket_collaboration_and_adhoc_approvals.sql');
        $this->assert(!str_contains($sqlsrv, 'ON DELETE SET NULL'), 'SQL Server Migration vermeidet ON DELETE SET NULL Multiple-Cascade-Paths (Msg 1785)');
        $this->assert(str_contains($sqlsrv, 'ON DELETE NO ACTION'), 'SQL Server Migration nutzt ON DELETE NO ACTION auf Sekundär-FKs');

        $order = (new DatabaseMigrationService())->getTableTransferOrder();
        $idxTickets = array_search('tickets', $order, true);
        $idxApprovals = array_search('ticket_approvals', $order, true);
        $idxVotes = array_search('ticket_approval_votes', $order, true);
        $idxCollabs = array_search('ticket_collaborations', $order, true);
        $idxGroups = array_search('custom_groups', $order, true);
        $idxPositions = array_search('org_positions', $order, true);

        $this->assert($idxVotes !== false && $idxVotes > $idxApprovals, 'TRANSFER_ORDER: ticket_approval_votes nach ticket_approvals');
        $this->assert($idxCollabs !== false && $idxCollabs > $idxTickets && $idxCollabs > $idxGroups && $idxCollabs > $idxPositions, 'TRANSFER_ORDER: ticket_collaborations nach Abhängigkeiten');

        // Multi-DBMS-Portabilität in TicketCollaborationRepository prüfen
        $repoSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/TicketCollaborationRepository.php');
        foreach (['ON DUPLICATE KEY', 'INSERT IGNORE', 'JSON_EXTRACT', 'DATE_ADD(', 'TIMESTAMPDIFF('] as $forbidden) {
            $this->assert(!str_contains($repoSrc, $forbidden), "TicketCollaborationRepository frei von Dialekt-Lock-in '{$forbidden}'");
        }
    }

    private function testCollaborationLifecycleAllFiveTargetTypesAndMails(): void
    {
        $env = $this->createEnvironment();
        /** @var F077Store $store */
        $store = $env['store'];
        /** @var TicketCollaborationService $collabSvc */
        $collabSvc = $env['collabService'];

        // 1. Person (Non-Staff Fachexperte) hinzuziehen
        $cUser = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:     1,
            targetType:   TicketCollaborationTargetType::USER,
            targetUserId: 3, // Non-Staff Fachexperte
            requestNote:  'Bitte Fachprüfung der ERP-Buchungsnummer vornehmen.',
            actorUserId:  2, // Agent im SC 1
        ));
        $this->assert($cUser->status === TicketCollaborationStatus::OPEN, 'Personen-Zuarbeit startet im Status OPEN');
        $this->assert($cUser->targetUserId === 3, 'Personen-Zuarbeit speichert Ziel-User');
        $this->assert($this->hasQueuedMail($store, 'ticket.collaborator_added', 'expert@example.test'), 'E-Mail ticket.collaborator_added an Fachexperten eingereiht');
        $this->assert($this->hasQueuedMailContaining($store, 'ticket.collaborator_added', '/tickets/1'), 'Zuarbeits-E-Mail enthält Deep-Link /tickets/1');

        // 2. Duplikat-Prüfung für offene Zuarbeit
        $dupThrown = false;
        try {
            $collabSvc->addCollaboration(new AddTicketCollaborationDto(
                ticketId:     1,
                targetType:   TicketCollaborationTargetType::USER,
                targetUserId: 3,
                requestNote:  'Nochmals angefragt',
                actorUserId:  2,
            ));
        } catch (ValidationException) {
            $dupThrown = true;
        }
        $this->assert($dupThrown, 'Doppelte offene Zuarbeit für dieselbe Person wird abgewiesen');

        // 3. Anti-Requester-Leak: Melder darf nicht als interner Zuarbeiter hinzugezogen werden
        $reqLeakThrown = false;
        try {
            $collabSvc->addCollaboration(new AddTicketCollaborationDto(
                ticketId:     1,
                targetType:   TicketCollaborationTargetType::USER,
                targetUserId: 1, // Melder des Tickets
                requestNote:  'Darf nicht erlaubt sein',
                actorUserId:  2,
            ));
        } catch (ValidationException) {
            $reqLeakThrown = true;
        }
        $this->assert($reqLeakThrown, 'Ursprünglicher Melder kann nicht als interner Zuarbeiter hinzugezogen werden');

        // 4. Custom Group, LDAP Group, IRM Position & anderes Service-Center hinzuziehen
        $cGroup = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:            1,
            targetType:          TicketCollaborationTargetType::CUSTOM_GROUP,
            targetCustomGroupId: 10,
            requestNote:         'Bitte Firewall-Regel prüfen.',
            actorUserId:         2,
        ));
        $this->assert($cGroup->targetType === TicketCollaborationTargetType::CUSTOM_GROUP, 'Custom-Group-Zuarbeit erstellt');
        $this->assert($this->hasQueuedMail($store, 'ticket.collaborator_added', 'group1@example.test'), 'Custom-Group-Mitglied per E-Mail benachrichtigt');

        $cLdap = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:            1,
            targetType:          TicketCollaborationTargetType::LDAP_GROUP,
            targetLdapGroupName: 'CN=IT-NetOps',
            requestNote:         'Switch-Port-Diagnose erforderlich.',
            actorUserId:         2,
        ));
        $this->assert($cLdap->targetLdapGroupName === 'CN=IT-NetOps', 'LDAP-Gruppen-Zuarbeit erstellt');

        $cPos = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:         1,
            targetType:       TicketCollaborationTargetType::IRM_POSITION,
            targetPositionId: 20,
            requestNote:      'Stellenbewertung durch Fachleitung.',
            actorUserId:      2,
        ));
        $this->assert($cPos->targetPositionId === 20, 'IRM-Stellen-Zuarbeit erstellt');
        $this->assert($this->hasQueuedMail($store, 'ticket.collaborator_added', 'boss@example.test'), 'IRM-Stelleninhaber per E-Mail benachrichtigt');

        // Eigenes führendes Service-Center (SC 1) darf nicht hinzugezogen werden
        $sameScThrown = false;
        try {
            $collabSvc->addCollaboration(new AddTicketCollaborationDto(
                ticketId:              1,
                targetType:            TicketCollaborationTargetType::SERVICE_CENTER,
                targetServiceCenterId: 1,
                requestNote:           'Eigenes SC',
                actorUserId:           2,
            ));
        } catch (ValidationException) {
            $sameScThrown = true;
        }
        $this->assert($sameScThrown, 'Führendes Service-Center kann nicht als Zuarbeits-Center hinzugezogen werden');

        $cSc = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:              1,
            targetType:            TicketCollaborationTargetType::SERVICE_CENTER,
            targetServiceCenterId: 2,
            requestNote:           'Bitte 2nd-Level-Analyse durch Infrastruktur-Center.',
            actorUserId:           2,
        ));
        $this->assert($cSc->targetServiceCenterId === 2, 'Anderes Service-Center zur Zuarbeit hinzugezogen');
        $this->assert($this->hasQueuedMail($store, 'ticket.collaborator_added', 'sc2@example.test'), 'Mitglied des Ziel-Service-Centers per E-Mail benachrichtigt');

        // 5. Zuarbeit durch hinzugezogenen Fachexperten als erledigt markieren
        $completed = $collabSvc->completeCollaboration(new CompleteTicketCollaborationDto(
            ticketId:        1,
            collaborationId: $cUser->id,
            completionNote:  'Buchungsnummer 4711 geprüft und freigegeben.',
            actorUserId:     3,
        ));
        $this->assert($completed->status === TicketCollaborationStatus::COMPLETED, 'Zuarbeit wurde auf COMPLETED gesetzt');
        $this->assert($completed->completedByUserId === 3, 'Erlediger wurde gespeichert');
        $this->assert($this->hasQueuedMail($store, 'ticket.collaborator_completed', 'agent1@example.test'), 'Abschluss-Mail an anfordernden Bearbeiter eingereiht');
        $this->assert($collabSvc->isUserActiveCollaboratorOnTicket(1, 3, 1), 'Erledigte Zuarbeit behält Lesezugriff bis zur Entfernung');

        // 6. Beteiligung entfernen -> sofortiger Zugriffsverlust (Fail-Closed)
        $removed = $collabSvc->removeCollaboration(new RemoveTicketCollaborationDto(
            ticketId:        1,
            collaborationId: $cUser->id,
            removalReason:   'Zuarbeit abgeschlossen, kein weiterer Zugriff nötig',
            actorUserId:     2,
        ));
        $this->assert($removed->status === TicketCollaborationStatus::REMOVED, 'Beteiligung auf REMOVED gesetzt');
        $this->assert(!$collabSvc->isUserActiveCollaboratorOnTicket(1, 3, 1), 'Nach Entfernung erlischt der Sonderzugriff für User 3 sofort');
    }

    private function testConfidentialServiceCenterDisclosureGuards(): void
    {
        $env = $this->createEnvironment();
        /** @var TicketCollaborationService $collabSvc */
        $collabSvc = $env['collabService'];
        /** @var ApprovalWorkflowService $apprSvc */
        $apprSvc = $env['approvalService'];

        // Ticket 2 liegt im vertraulichen Service-Center 3 (HR / Personal)
        $collabBlocked = false;
        try {
            $collabSvc->addCollaboration(new AddTicketCollaborationDto(
                ticketId:                 2,
                targetType:               TicketCollaborationTargetType::USER,
                targetUserId:             3, // extern zum HR-Center
                requestNote:              'Rechtliche Einschätzung',
                actorUserId:              8, // HR-Agent in SC 3
                confidentialAcknowledged: false,
            ));
        } catch (ValidationException) {
            $collabBlocked = true;
        }
        $this->assert($collabBlocked, 'Vertrauliches Service-Center blockiert externe Zuarbeit ohne Bestätigung');

        $collabOk = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:                 2,
            targetType:               TicketCollaborationTargetType::USER,
            targetUserId:             3,
            requestNote:              'Rechtliche Einschätzung',
            actorUserId:              8,
            confidentialAcknowledged: true,
        ));
        $this->assert($collabOk->confidentialAcknowledged === true, 'Externe Zuarbeit im vertraulichen SC mit Bestätigung protokolliert');

        $apprBlocked = false;
        try {
            $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
                ticketId:                 2,
                title:                    'Sonderfreigabe Personalakte',
                requestReason:            'Abstimmung mit Fachleitung',
                approverSource:           WorkflowApproverSource::USER,
                approverUserId:           4,
                actorUserId:              8,
                confidentialAcknowledged: false,
            ));
        } catch (ValidationException) {
            $apprBlocked = true;
        }
        $this->assert($apprBlocked, 'Vertrauliches Service-Center blockiert externe Ad-hoc-Genehmigung ohne Bestätigung');

        $apprOk = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:                 2,
            title:                    'Sonderfreigabe Personalakte',
            requestReason:            'Abstimmung mit Fachleitung',
            approverSource:           WorkflowApproverSource::USER,
            approverUserId:           4,
            actorUserId:              8,
            confidentialAcknowledged: true,
        ));
        $this->assert($apprOk->confidentialAcknowledged === true, 'Externe Ad-hoc-Genehmigung im vertraulichen SC mit Bestätigung protokolliert');
    }

    private function testCollaboratorAccessRightsAndInternalOnlyComments(): void
    {
        $env = $this->createEnvironment();
        /** @var F077Store $store */
        $store = $env['store'];
        /** @var TicketCollaborationService $collabSvc */
        $collabSvc = $env['collabService'];
        /** @var TicketService $ticketSvc */
        $ticketSvc = $env['ticketService'];

        // Ohne Beteiligung: User 3 (Non-Staff Fachexperte) hat keinen Zugriff auf Ticket 1
        $deniedBefore = false;
        try {
            $ticketSvc->getTicketDetailsForUser(1, 3, UserRole::REQUESTER, false, 'requester');
        } catch (AuthorizationException) {
            $deniedBefore = true;
        }
        $this->assert($deniedBefore, 'Ohne Beteiligung wird Zugriff für fremden Benutzer fail-closed abgewiesen');

        // Hinzuziehen von User 3
        $collab = $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:     1,
            targetType:   TicketCollaborationTargetType::USER,
            targetUserId: 3,
            requestNote:  'Bitte Logdatei prüfen',
            actorUserId:  2,
        ));

        // Details inkl. interner Notizen & Anhänge sichtbar, keine Statusübergänge
        $details = $ticketSvc->getTicketDetailsForUser(1, 3, UserRole::REQUESTER, false, 'requester');
        $this->assert($details['isActiveCollaborator'] === true, 'Details markieren User 3 als aktiven Zuarbeiter');
        $this->assert($details['hasStaffCenterAccess'] === false, 'Non-Staff Zuarbeiter erhält kein Staff-Center-Recht');
        $this->assert($details['allowedNextStatuses'] === [], 'Zuarbeiter erhält keine Status-Übergänge');
        $this->assert(count($details['comments']) >= 2, 'Zuarbeiter sieht interne Kommentare inkl. Bestandsnotiz');
        $this->assert(count($details['attachments']) === 1, 'Zuarbeiter sieht auch interne Anhänge');

        // Internen Anhang herunterladen erlaubt
        $attResult = $ticketSvc->getAuthorizedAttachmentForDownload(1, 501, 3, UserRole::REQUESTER, false, 'requester');
        $this->assert($attResult['attachment']->id === 501 && $attResult['attachment']->isInternal === true, 'Zuarbeiter darf internen Anhang herunterladen');

        // Interner Kommentar erlaubt
        $internalComment = $ticketSvc->addComment(new AddTicketCommentDto(
            ticketId:   1,
            authorId:   3,
            authorRole: UserRole::REQUESTER,
            body:       'Interne Facheinschätzung: Ursache im Modul X.',
            isInternal: true,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'PHPUnit',
        ));
        $this->assert($internalComment->id > 0 && $internalComment->isInternal === true, 'Non-Staff Zuarbeiter darf internen Kommentar speichern');

        // Öffentlicher Kundenkommentar für Zuarbeiter VERBOTEN
        $publicDenied = false;
        try {
            $ticketSvc->addComment(new AddTicketCommentDto(
                ticketId:   1,
                authorId:   3,
                authorRole: UserRole::REQUESTER,
                body:       'Unzulässige Kundenantwort',
                isInternal: false,
                attachment: null,
                ipAddress:  '127.0.0.1',
                userAgent:  'PHPUnit',
            ));
        } catch (AuthorizationException) {
            $publicDenied = true;
        }
        $this->assert($publicDenied, 'Zuarbeiter darf KEINE öffentlichen Kundenkommentare absenden');

        // Statuswechsel für Zuarbeiter VERBOTEN
        $statusDenied = false;
        try {
            $ticketSvc->changeStatus(new ChangeTicketStatusDto(
                ticketId:          1,
                targetStatus:      TicketStatus::RESOLVED,
                expectedVersion:   1,
                actorUserId:       3,
                actorRole:         UserRole::REQUESTER,
                resolutionSummary: 'Darf nicht klappen',
                comment:           null,
                isInternalComment: false,
                ipAddress:         '127.0.0.1',
                userAgent:         'PHPUnit',
            ));
        } catch (AuthorizationException) {
            $statusDenied = true;
        }
        $this->assert($statusDenied, 'Zuarbeiter darf den Ticket-Status NICHT verändern');

        // Nach Entfernen der Beteiligung: sofortiger 403 für Details UND Anhang-Download
        $collabSvc->removeCollaboration(new RemoveTicketCollaborationDto(
            ticketId:        1,
            collaborationId: $collab->id,
            removalReason:   'Beendet',
            actorUserId:     2,
        ));

        $deniedAfterDetails = false;
        try {
            $ticketSvc->getTicketDetailsForUser(1, 3, UserRole::REQUESTER, false, 'requester');
        } catch (AuthorizationException) {
            $deniedAfterDetails = true;
        }
        $this->assert($deniedAfterDetails, 'Nach Entfernen wird Ticket-Zugriff sofort blockiert');

        $deniedAfterAttachment = false;
        try {
            $ticketSvc->getAuthorizedAttachmentForDownload(1, 501, 3, UserRole::REQUESTER, false, 'requester');
        } catch (AuthorizationException) {
            $deniedAfterAttachment = true;
        }
        $this->assert($deniedAfterAttachment, 'Nach Entfernen wird auch Anhang-Download sofort blockiert');
    }

    private function testAdhocApprovalsSourcesDouble4ApAndQuorum(): void
    {
        $env = $this->createEnvironment();
        /** @var F077Store $store */
        $store = $env['store'];
        /** @var ApprovalWorkflowService $apprSvc */
        $apprSvc = $env['approvalService'];

        // 1. Person + expliziter Stellvertreter (inkl. E-Mail an beide)
        $apprUser = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:       1,
            title:          'Kostenfreigabe Ersatzserver',
            requestReason:  'Hardwaredefekt erfordert Neubeschaffung',
            approverSource: WorkflowApproverSource::USER,
            approverUserId: 4, // Boss
            deputyUserId:   5, // Deputy
            actorUserId:    2, // Agent
        ));
        $this->assert($apprUser->isAdhoc === true, 'Ad-hoc-Flag gesetzt');
        $this->assert($apprUser->requestedByUserId === 2, 'Anfordernder Bearbeiter protokolliert');
        $this->assert($this->hasQueuedMail($store, 'approval.requested', 'boss@example.test'), 'Genehmiger erhält approval.requested Mail');
        $this->assert($this->hasQueuedMail($store, 'approval.requested', 'deputy@example.test'), 'Expliziter Stellvertreter erhält approval.requested Mail');

        // Doppelte 4AP-Sperre: Weder Melder (User 1) noch anfordernder Agent (User 2) dürfen entscheiden (selbst als Admin!)
        $this->assert(!$apprSvc->canUserDecideApproval($apprUser, 1, 'admin'), '4AP: Melder darf eigenes Ticket selbst als Admin nicht genehmigen');
        $this->assert(!$apprSvc->canUserDecideApproval($apprUser, 2, 'admin'), '4AP: Anfordernder Bearbeiter darf eigene Anfrage selbst als Admin nicht genehmigen');
        $this->assert($apprSvc->canUserDecideApproval($apprUser, 4, 'approver'), 'Benannter Genehmiger darf entscheiden');
        $this->assert($apprSvc->canUserDecideApproval($apprUser, 5, 'requester'), 'Expliziter Stellvertreter darf entscheiden');

        // Selbst-Anforderung an sich selbst oder Melder bereits bei Erstellung blockiert
        $selfBlocked = false;
        try {
            $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
                ticketId:       1,
                title:          'Eigenfreigabe',
                requestReason:  'Test',
                approverSource: WorkflowApproverSource::USER,
                approverUserId: 2,
                actorUserId:    2,
            ));
        } catch (ValidationException) {
            $selfBlocked = true;
        }
        $this->assert($selfBlocked, 'Ad-hoc-Genehmigung an sich selbst wird abgewiesen');

        // 2. IRM-Vorgesetzter des Melders (aus org_positions.supervisor_position_id)
        $preview = $apprSvc->resolveRequesterSupervisorPreview(1);
        $this->assert($preview !== null && $preview['position_id'] === 20 && $preview['user_id'] === 4, 'IRM-Vorgesetzter des Melders korrekt über Hierarchie aufgelöst');

        $apprSup = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:       1,
            title:          'Vorgesetzten-Freigabe',
            requestReason:  'Freigabe für Sonderberechtigung',
            approverSource: WorkflowApproverSource::IRM_SUPERVISOR,
            actorUserId:    2,
        ));
        $this->assert($apprSup->approverSource === WorkflowApproverSource::IRM_SUPERVISOR->value, 'IRM_SUPERVISOR Quelle gespeichert');
        $this->assert($apprSup->positionId === 20 && $apprSup->approverId === 4, 'Vorgesetzten-Stelle und -Person verknüpft');

        // 3. Mehr-Augen-Quorum (2 von 2) auf Custom Group 10 (Mitglieder: User 6 und User 7)
        $apprQuorum = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:               1,
            title:                  '4-Augen-Freigabe Firewall-Änderung',
            requestReason:          'Sicherheitskritische Port-Öffnung',
            approverSource:         WorkflowApproverSource::CUSTOM_GROUP,
            customGroupId:          10,
            requiredApprovalsCount: 2,
            actorUserId:            2,
        ));
        $this->assert($apprQuorum->requiredApprovalsCount === 2, 'Quorum 2 gespeichert');
        $this->assert($apprSvc->canUserDecideApproval($apprQuorum, 6, 'requester'), 'Gruppenmitglied 1 stimmberechtigt');
        $this->assert($apprSvc->canUserDecideApproval($apprQuorum, 7, 'requester'), 'Gruppenmitglied 2 stimmberechtigt');

        // Stimme 1 (User 6): Genehmigung bleibt PENDING mit 1/2 Stimmen
        $apprSvc->decide(new DecideApprovalDto(
            approvalId:       $apprQuorum->id,
            decision:         ApprovalStatus::APPROVED,
            comment:          'Netzwerk-Prüfung OK',
            userId:           6,
            userRoleSlug:     'requester',
            expectedTicketId: 1,
        ));
        $afterVote1 = $store->approvals[$apprQuorum->id];
        $this->assert($afterVote1->status === ApprovalStatus::PENDING, 'Nach 1 von 2 Stimmen bleibt Status PENDING');
        $this->assert(count($store->votes[$apprQuorum->id] ?? []) === 1, '1 Einzelstimme protokolliert');

        // Doppelabstimmung durch User 6 strikt blockiert
        $this->assert(!$apprSvc->canUserDecideApproval($afterVote1->withVotes($store->votes[$apprQuorum->id]), 6, 'requester'), 'Doppelabstimmung im Quorum für User 6 gesperrt');
        $doubleVoteBlocked = false;
        try {
            $apprSvc->decide(new DecideApprovalDto(
                approvalId:       $apprQuorum->id,
                decision:         ApprovalStatus::APPROVED,
                comment:          'Zweite Stimme',
                userId:           6,
                userRoleSlug:     'requester',
                expectedTicketId: 1,
            ));
        } catch (AuthorizationException) {
            $doubleVoteBlocked = true;
        }
        $this->assert($doubleVoteBlocked, 'Zweiter Abstimmungsversuch derselben Person wird mit AuthorizationException blockiert');

        // Stimme 2 (User 7): Quorum 2/2 erreicht -> APPROVED & Entscheidungs-Mail
        $apprSvc->decide(new DecideApprovalDto(
            approvalId:       $apprQuorum->id,
            decision:         ApprovalStatus::APPROVED,
            comment:          'Sicherheits-Prüfung OK',
            userId:           7,
            userRoleSlug:     'requester',
            expectedTicketId: 1,
        ));
        $afterVote2 = $store->approvals[$apprQuorum->id];
        $this->assert($afterVote2->status === ApprovalStatus::APPROVED, 'Nach 2 von 2 Stimmen wechselt Status auf APPROVED');
        $this->assert(count($store->votes[$apprQuorum->id] ?? []) === 2, 'Beide Einzelstimmen protokolliert');
        $this->assert($this->hasQueuedMail($store, 'approval.decided', 'agent1@example.test'), 'Entscheidungs-Mail approval.decided an Bearbeiter eingereiht');
    }

    private function testClosureLockAndAdhocCancellationAndDagIsolation(): void
    {
        $env = $this->createEnvironment();
        /** @var F077Store $store */
        $store = $env['store'];
        /** @var ApprovalWorkflowService $apprSvc */
        $apprSvc = $env['approvalService'];
        /** @var TicketCollaborationService $collabSvc */
        $collabSvc = $env['collabService'];
        /** @var TicketService $ticketSvc */
        $ticketSvc = $env['ticketService'];

        // Unabhängigen Template-Workflow-Schritt hinterlegen (muss von Ad-hoc-Ablehnung unberührt bleiben)
        $store->workflowSteps[901] = new TicketWorkflowStep(
            id:                   901,
            ticketId:             1,
            stepKey:              'template_subtask_1',
            name:                 'Reguläre Bereitstellung',
            stepType:             WorkflowStepType::SUBTASK,
            status:               WorkflowStepStatus::IN_PROGRESS,
            dependsOn:            [],
            isVisibleToRequester: true,
            config:               [],
            linkedEntityType:     null,
            linkedEntityId:       null,
            errorMessage:         null,
            completedAt:          null,
            createdAt:            new DateTimeImmutable('2026-12-12 09:00:00', new DateTimeZone('UTC')),
            updatedAt:            new DateTimeImmutable('2026-12-12 09:00:00', new DateTimeZone('UTC')),
        );

        // Offene Zuarbeit hinzufügen (darf Ticket-Abschluss NICHT blockieren)
        $collabSvc->addCollaboration(new AddTicketCollaborationDto(
            ticketId:     1,
            targetType:   TicketCollaborationTargetType::USER,
            targetUserId: 3,
            requestNote:  'Optionale Rückmeldung',
            actorUserId:  2,
        ));

        // 1. Ad-hoc-Genehmigung mit Quorum 2 anfordern & per Veto (1 Ablehnung) sofort ablehnen
        $apprVeto = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:               1,
            title:                  'Sonderausnahme',
            requestReason:          'Prüfung Veto-Regel',
            approverSource:         WorkflowApproverSource::CUSTOM_GROUP,
            customGroupId:          10,
            requiredApprovalsCount: 2,
            actorUserId:            2,
        ));

        // Harte Abschlusssperre aktiv während Genehmigung PENDING
        $resolveBlocked = false;
        try {
            $ticketSvc->changeStatus(new ChangeTicketStatusDto(
                ticketId:          1,
                targetStatus:      TicketStatus::RESOLVED,
                expectedVersion:   1,
                actorUserId:       2,
                actorRole:         UserRole::AGENT,
                resolutionSummary: 'Lösungsversuch trotz offener Genehmigung',
                comment:           null,
                isInternalComment: false,
                ipAddress:         '127.0.0.1',
                userAgent:         'PHPUnit',
            ));
        } catch (ValidationException) {
            $resolveBlocked = true;
        }
        $this->assert($resolveBlocked, 'Harte Abschlusssperre blockiert RESOLVED bei offener Genehmigung');

        // Normaler Bearbeitungsstatuswechsel bleibt trotz offener Genehmigung möglich
        $inProgressTicket = $ticketSvc->changeStatus(new ChangeTicketStatusDto(
            ticketId:          1,
            targetStatus:      TicketStatus::IN_PROGRESS,
            expectedVersion:   1,
            actorUserId:       2,
            actorRole:         UserRole::AGENT,
            resolutionSummary: null,
            comment:           null,
            isInternalComment: false,
            ipAddress:         '127.0.0.1',
            userAgent:         'PHPUnit',
        ));
        $this->assert($inProgressTicket->status === TicketStatus::IN_PROGRESS, 'Normaler Statuswechsel (IN_PROGRESS) bleibt trotz offener Genehmigung möglich');

        // 1 Ablehnung wirkt als sofortiges Veto, ohne den Template-Workflow-Schritt abzubrechen
        $apprSvc->decide(new DecideApprovalDto(
            approvalId:       $apprVeto->id,
            decision:         ApprovalStatus::REJECTED,
            comment:          'Sicherheitsrisiko zu hoch',
            userId:           6,
            userRoleSlug:     'requester',
            expectedTicketId: 1,
        ));
        $this->assert($store->approvals[$apprVeto->id]->status === ApprovalStatus::REJECTED, 'Einzelne Ablehnung im Quorum wirkt als sofortiges Veto');
        $this->assert($store->workflowSteps[901]->status === WorkflowStepStatus::IN_PROGRESS, 'Ablehnung einer Ad-hoc-Genehmigung bricht reguläre Template-Workflow-Schritte NICHT ab');

        // 2. Zweite Ad-hoc-Genehmigung anfordern und stornieren -> entzieht Genehmiger-Zugriff sofort & hebt Abschlusssperre auf
        $apprCancel = $apprSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:       1,
            title:          'Stornierbare Genehmigung',
            requestReason:  'Test Stornierung',
            approverSource: WorkflowApproverSource::USER,
            approverUserId: 4,
            actorUserId:    2,
        ));
        $this->assert($apprSvc->isUserAuthorizedApproverForTicket(1, 4, 'approver'), 'Genehmiger 4 hat Lesezugriff solange Genehmigung nicht storniert ist');

        // Kurze Begründung (<5 Zeichen) wird abgelehnt
        $shortReasonBlocked = false;
        try {
            $apprSvc->cancelAdhocApproval(new CancelAdhocApprovalDto(
                ticketId:           1,
                approvalId:         $apprCancel->id,
                cancellationReason: 'abc',
                actorUserId:        2,
            ));
        } catch (ValidationException) {
            $shortReasonBlocked = true;
        }
        $this->assert($shortReasonBlocked, 'Stornierung erfordert aussagekräftige Pflichtbegründung');

        $cancelled = $apprSvc->cancelAdhocApproval(new CancelAdhocApprovalDto(
            ticketId:           1,
            approvalId:         $apprCancel->id,
            cancellationReason: 'Anforderung hat sich fachlich erledigt',
            actorUserId:        2,
        ));
        $this->assert($cancelled->status === ApprovalStatus::CANCELLED, 'Ad-hoc-Genehmigung erfolgreich auf CANCELLED gesetzt');
        $this->assert(!$apprSvc->isUserAuthorizedApproverForTicket(1, 4, 'approver'), 'Nach Stornierung erlischt Sonderzugriff des Genehmigers sofort');

        // Jetzt sind keine offenen Genehmigungen mehr vorhanden (obwohl Zuarbeit noch offen!) -> RESOLVED funktioniert!
        $resolved = $ticketSvc->changeStatus(new ChangeTicketStatusDto(
            ticketId:          1,
            targetStatus:      TicketStatus::RESOLVED,
            expectedVersion:   $inProgressTicket->version,
            actorUserId:       2,
            actorRole:         UserRole::AGENT,
            resolutionSummary: 'Erfolgreich gelöst trotz offener Zuarbeit',
            comment:           null,
            isInternalComment: false,
            ipAddress:         '127.0.0.1',
            userAgent:         'PHPUnit',
        ));
        $this->assert($resolved->status === TicketStatus::RESOLVED, 'Offene Zuarbeit blockiert Ticket-Lösung NICHT; nach Stornierung der Genehmigung ist RESOLVED zulässig');
    }

    private function testViewsFocusBannerRequesterPrivacyIndexAndDashboard(): void
    {
        $now = new DateTimeImmutable('2026-12-12 09:30:00', new DateTimeZone('UTC'));
        $ticket = new Ticket(
            id: 42,
            ticketNumber: 'INC#2026-12-12-0042',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 1,
            requesterName: 'Max Melder',
            requesterEmail: 'melder@example.test',
            requesterDepartment: 'Vertrieb',
            assignedAgentId: 2,
            assignedAgentName: 'Anna Agent',
            masterTicketId: null,
            title: 'ERP-Export fehlgeschlagen',
            description: 'Beim Monatsabschluss tritt Fehler 500 auf.',
            category: 'ERP & Fachanwendungen',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::MEDIUM,
            urgency: Urgency::HIGH,
            priority: Priority::P2_HIGH,
            customFields: null,
            resolutionSummary: null,
            resolvedAt: null,
            closedAt: null,
            version: 3,
            createdAt: $now,
            updatedAt: $now,
            serviceCenterId: 3,
            serviceCenterName: 'Personal / Vertraulich',
        );

        $openCollab = new TicketCollaboration(
            id: 71,
            ticketId: 42,
            targetType: TicketCollaborationTargetType::USER,
            targetUserId: 3,
            targetUserName: 'Clara Fachexpertin',
            targetCustomGroupId: null,
            targetCustomGroupName: null,
            targetLdapGroupName: null,
            targetPositionId: null,
            targetPositionName: null,
            targetServiceCenterId: null,
            targetServiceCenterName: null,
            requestNote: 'GEHEIMER_INTERNER_ZUARBEITSHINWEIS_XYZ',
            status: TicketCollaborationStatus::OPEN,
            requestedByUserId: 2,
            requestedByUserName: 'Anna Agent',
            completedByUserId: null,
            completedByUserName: null,
            completionNote: null,
            completedAt: null,
            removedByUserId: null,
            removedByUserName: null,
            removalReason: null,
            removedAt: null,
            confidentialAcknowledged: true,
            createdAt: $now,
            updatedAt: $now,
        );

        $vote1 = new TicketApprovalVote(
            id: 1,
            approvalId: 88,
            voterUserId: 6,
            voterName: 'Bernd Prüfer',
            decision: ApprovalStatus::APPROVED,
            comment: 'Teilfreigabe erteilt',
            isDeputyDecision: false,
            deputyType: null,
            decidedAt: $now,
        );

        $adhocApproval = new TicketApproval(
            id: 88,
            ticketId: 42,
            stepNumber: 1,
            approverId: null,
            approverName: null,
            roleSlug: 'custom_group',
            status: ApprovalStatus::PENDING,
            comment: null,
            decidedAt: null,
            createdAt: $now,
            approverSource: WorkflowApproverSource::CUSTOM_GROUP->value,
            customGroupId: 10,
            customGroupName: 'Security-Board',
            isAdhoc: true,
            title: 'Freigabe Sonder-Export',
            requestReason: 'INTERNE_GENEHMIGUNGSBEGRUENDUNG_ABC',
            requestedByUserId: 2,
            requestedByName: 'Anna Agent',
            requiredApprovalsCount: 2,
            approvedVotesCount: 1,
            votes: [$vote1],
            confidentialAcknowledged: true,
        );

        // 1. Staff-Ansicht im vertraulichen Center
        $_SESSION['user_id'] = 2;
        $_SESSION['role_slug'] = 'agent';
        $_SESSION['permissions'] = ['ticket.view.all', 'ticket.work', 'ticket.assign', 'ticket.collaborate', 'ticket.approval.request'];

        $staffHtml = $this->renderView('views/tickets/show.php', [
            'ticket'                     => $ticket,
            'catalogItem'                => null,
            'comments'                   => [],
            'attachments'                => [],
            'allowedNextStatuses'        => [TicketStatus::RESOLVED],
            'assignableStaff'            => [],
            'currentRole'                => UserRole::AGENT,
            'serviceCenters'             => [],
            'slaMetrics'                 => null,
            'slaPauses'                  => [],
            'subtasks'                   => [],
            'approvals'                  => [$adhocApproval],
            'decidableApprovalIds'       => [], // 4AP: Agent 2 darf eigene Anfrage nicht entscheiden
            'workflowSteps'              => [],
            'isWorkflowBlocked'          => false,
            'childTickets'               => [],
            'collaborations'             => [$openCollab],
            'myOpenCollaborations'       => [],
            'hasStaffCenterAccess'       => true,
            'isActiveCollaborator'       => false,
            'isActiveApprover'           => false,
            'canCollaborate'             => true,
            'canRequestApproval'         => true,
            'isConfidentialCenter'       => true,
            'allActiveUsers'             => [],
            'activeCustomGroups'         => [],
            'activeOrgPositions'         => [],
            'ldapGroupNames'             => ['CN=IT-NetOps'],
            'requesterSupervisorPreview' => ['position_id' => 20, 'position_name' => 'Vertriebsleitung', 'user_id' => 4, 'user_name' => 'Gisela Chefin'],
            'hasPendingApprovals'        => true,
        ]);

        $this->assert(str_contains($staffHtml, 'id="drawer-panel-collaborate"'), 'Staff-Ansicht enthält Hinzuziehen-Drawer');
        $this->assert(str_contains($staffHtml, 'id="drawer-panel-approval"'), 'Staff-Ansicht enthält Ad-hoc-Genehmigungs-Drawer');
        $this->assert(str_contains($staffHtml, 'name="confidential_acknowledged"'), 'Vertrauliches Center zeigt Pflicht-Bestätigungs-Checkbox');
        $this->assert(str_contains($staffHtml, 'Gisela Chefin'), 'IRM-Vorgesetzten-Vorschau im Genehmigungs-Drawer sichtbar');
        $this->assert(str_contains($staffHtml, 'Quorum: 1 / 2'), 'Quorum-Fortschritt (1 / 2) in Genehmigungskarte sichtbar');
        $this->assert(str_contains($staffHtml, 'Bernd Prüfer'), 'Einzelstimmen-Protokoll zeigt Abstimmenden');
        $this->assert(str_contains($staffHtml, 'cancel-approval-form-88'), 'Stornierungs-Formular für offene Ad-hoc-Genehmigung vorhanden');
        $this->assert(!str_contains($staffHtml, 'action="/tickets/42/approvals/decide"'), '4AP: Staff-Anforderer sieht KEINE Genehmigen/Ablehnen-Buttons');

        // 2. Non-Staff Zuarbeiter-Ansicht
        $_SESSION['user_id'] = 3;
        $_SESSION['role_slug'] = 'requester';
        $_SESSION['permissions'] = ['ticket.view.own'];

        $collabHtml = $this->renderView('views/tickets/show.php', [
            'ticket'               => $ticket,
            'catalogItem'          => null,
            'comments'             => [],
            'attachments'          => [],
            'allowedNextStatuses'  => [],
            'assignableStaff'      => [],
            'currentRole'          => UserRole::REQUESTER,
            'serviceCenters'       => [],
            'slaMetrics'           => null,
            'slaPauses'            => [],
            'subtasks'             => [],
            'approvals'            => [$adhocApproval],
            'decidableApprovalIds' => [88 => true],
            'workflowSteps'        => [],
            'isWorkflowBlocked'    => false,
            'childTickets'         => [],
            'collaborations'       => [$openCollab],
            'myOpenCollaborations' => [$openCollab],
            'hasStaffCenterAccess' => false,
            'isActiveCollaborator' => true,
            'isActiveApprover'     => true,
            'canCollaborate'       => false,
            'canRequestApproval'   => false,
            'hasPendingApprovals'  => true,
        ]);

        $this->assert(str_contains($collabHtml, 'id="ticket-personal-focus-banner"'), 'Zuarbeiter/Genehmiger sieht persönliches Aktions-Fokusbanner');
        $this->assert(str_contains($collabHtml, '<input type="hidden" name="visibility" value="internal">'), 'Zuarbeiter-Kommentarfeld ist fest auf intern gesperrt');
        $this->assert(!str_contains($collabHtml, 'id="form-ticket-email"'), 'Zuarbeiter sieht keinen Kunden-E-Mail-Tab');
        $this->assert(str_contains($collabHtml, 'complete-collab-form-71'), 'Zuarbeiter sieht Erledigt-Formular');
        $this->assert(str_contains($collabHtml, 'action="/tickets/42/approvals/decide"'), 'Berechtigter Genehmiger sieht Entscheidungsformular');

        // 3. Melder-Ansicht: neutrale Transparenz OHNE interne Geheimnisse
        $_SESSION['user_id'] = 1;
        $_SESSION['role_slug'] = 'requester';
        $_SESSION['permissions'] = ['ticket.view.own'];

        $requesterHtml = $this->renderView('views/tickets/show.php', [
            'ticket'               => $ticket,
            'catalogItem'          => null,
            'comments'             => [],
            'attachments'          => [],
            'allowedNextStatuses'  => [],
            'assignableStaff'      => [],
            'currentRole'          => UserRole::REQUESTER,
            'serviceCenters'       => [],
            'slaMetrics'           => null,
            'slaPauses'            => [],
            'subtasks'             => [],
            'approvals'            => [$adhocApproval],
            'decidableApprovalIds' => [],
            'workflowSteps'        => [],
            'isWorkflowBlocked'    => false,
            'childTickets'         => [],
            'collaborations'       => [$openCollab],
            'myOpenCollaborations' => [],
            'hasStaffCenterAccess' => false,
            'isActiveCollaborator' => false,
            'isActiveApprover'     => false,
            'canCollaborate'       => false,
            'canRequestApproval'   => false,
            'hasPendingApprovals'  => true,
        ]);

        $this->assert(str_contains($requesterHtml, 'Interne Zuarbeit'), 'Melder sieht neutralen Hinweis auf laufende interne Zuarbeit');
        $this->assert(!str_contains($requesterHtml, 'GEHEIMER_INTERNER_ZUARBEITSHINWEIS_XYZ'), 'Melder sieht KEINE internen Zuarbeits-Notizen');
        $this->assert(!str_contains($requesterHtml, 'Clara Fachexpertin'), 'Melder sieht KEINE internen Zuarbeiter-Namen');
        $this->assert(str_contains($requesterHtml, 'Freigabe Sonder-Export') && str_contains($requesterHtml, 'Quorum: 1 / 2'), 'Melder sieht transparent Titel & Quorum-Fortschritt der Genehmigung');
        $this->assert(!str_contains($requesterHtml, 'INTERNE_GENEHMIGUNGSBEGRUENDUNG_ABC'), 'Melder sieht KEINE interne Genehmigungsbegründung');

        // 4. Ticket-Übersicht (/tickets) mit Schnellfiltern & Zeilen-Badges
        $indexHtml = $this->renderView('views/tickets/index.php', [
            'tickets'                => [$ticket],
            'stats'                  => ['total' => 1, 'open_incidents' => 1, 'open_requests' => 0, 'pending' => 0],
            'filter'                 => new TicketFilterDto(involvementFilter: 'collaborations'),
            'canViewAll'             => false,
            'currentUserId'          => 3,
            'userCenters'            => [],
            'selectedCenterId'       => null,
            'assignableStaff'        => [],
            'selectedAssigneeFilter' => '',
            'columnDefinitions'      => null,
            'tablePreferences'       => null,
            'involvementCounts'      => ['collaborations' => 2, 'open_collaborations' => 1, 'pending_approvals' => 1],
            'involvementTicketIds'   => ['collaborations' => [42], 'open_collaborations' => [42], 'pending_approvals' => [42]],
        ]);
        $this->assert(str_contains($indexHtml, 'involvement=collaborations'), 'Ticket-Liste bietet Schnellfilter Hinzugezogen / Zuarbeiten');
        $this->assert(str_contains($indexHtml, 'involvement=pending_approvals'), 'Ticket-Liste bietet Schnellfilter Offene Genehmigungen');
        $this->assert(str_contains($indexHtml, 'Genehmigung offen') && str_contains($indexHtml, 'Zuarbeit offen'), 'Ticket-Liste markiert betroffene Zeilen mit Beteiligungs-Badges');

        // 5. Dashboard-Kachel
        $_ENV['MODULE_TICKETING_ENABLED'] = 'true';
        $dashHtml = $this->renderView('views/dashboard/index.php', [
            'activeUserCount'   => 10,
            'auditLogCount'     => 25,
            'ticketStats'       => ['total' => 1, 'open_incidents' => 1, 'open_requests' => 0, 'pending' => 0],
            'involvementCounts' => ['collaborations' => 2, 'open_collaborations' => 1, 'pending_approvals' => 2],
            'recentAuditLogs'   => [],
            'activeBanners'     => [],
            'irmStats'          => ['active_entitlements' => 0, 'assigned_positions' => 0],
        ]);
        $this->assert(str_contains($dashHtml, 'id="dashboard-involvement-widget"'), 'Dashboard rendert Kachel für offene Zuarbeiten & Genehmigungen');
        $this->assert(str_contains($dashHtml, '/tickets?involvement=pending_approvals'), 'Dashboard verlinkt direkt auf Offene Genehmigungen');
        $this->assert(str_contains($dashHtml, '/tickets?involvement=collaborations'), 'Dashboard verlinkt direkt auf Offene Zuarbeiten');
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderView(string $relPath, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $this->rootDir . '/' . $relPath;
        return (string) ob_get_clean();
    }

    private function hasQueuedMail(F077Store $store, string $eventName, string $recipientEmail): bool
    {
        foreach ($store->queuedMails as $m) {
            if ($m->eventName === $eventName && strcasecmp($m->recipientEmail, $recipientEmail) === 0) {
                return true;
            }
        }
        return false;
    }

    private function hasQueuedMailContaining(F077Store $store, string $eventName, string $needle): bool
    {
        foreach ($store->queuedMails as $m) {
            if ($m->eventName === $eventName && str_contains($m->bodyText, $needle)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Erzeugt eine vollständig verdrahtete In-Memory-Testumgebung ohne externe DB-Abhängigkeit.
     *
     * @return array<string, mixed>
     */
    private function createEnvironment(): array
    {
        $now = new DateTimeImmutable('2026-12-12 09:00:00', new DateTimeZone('UTC'));
        $clock = new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };

        $pdo = new F077DummyPdo();
        $store = new F077Store();

        // Benutzer:
        // 1 = Melder (Requester) -> Stelle 21 (untergeordnet Stelle 20)
        // 2 = Agent im SC 1 (Standard)
        // 3 = Non-Staff Fachexperte (Requester)
        // 4 = Chefin / Vorgesetzte (Approver) -> Stelle 20
        // 5 = Expliziter Stellvertreter
        // 6 = Gruppenmitglied 1 (Custom Group 10)
        // 7 = Gruppenmitglied 2 (Custom Group 10)
        // 8 = HR-Agent im vertraulichen SC 3
        // 9 = Agent im SC 2 (Infrastruktur)
        $mkUser = static fn(int $id, string $username, string $email, string $first, string $last, int $roleId, UserRole $role): User => new User(
            id: $id,
            roleId: $roleId,
            role: $role,
            roleName: $role->label(),
            username: $username,
            email: $email,
            passwordHash: 'hash',
            firstName: $first,
            lastName: $last,
            department: 'Abteilung',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            locale: 'de',
        );

        $store->users = [
            1 => $mkUser(1, 'melder', 'melder@example.test', 'Max', 'Melder', 1, UserRole::REQUESTER),
            2 => $mkUser(2, 'agent1', 'agent1@example.test', 'Anna', 'Agent', 2, UserRole::AGENT),
            3 => $mkUser(3, 'expert', 'expert@example.test', 'Clara', 'Fachexpertin', 1, UserRole::REQUESTER),
            4 => $mkUser(4, 'boss', 'boss@example.test', 'Gisela', 'Chefin', 4, UserRole::APPROVER),
            5 => $mkUser(5, 'deputy', 'deputy@example.test', 'Dieter', 'Vertreter', 1, UserRole::REQUESTER),
            6 => $mkUser(6, 'group1', 'group1@example.test', 'Bernd', 'Gruppe1', 1, UserRole::REQUESTER),
            7 => $mkUser(7, 'group2', 'group2@example.test', 'Britta', 'Gruppe2', 1, UserRole::REQUESTER),
            8 => $mkUser(8, 'hragent', 'hr@example.test', 'Hanna', 'Personal', 2, UserRole::AGENT),
            9 => $mkUser(9, 'sc2agent', 'sc2@example.test', 'Stefan', 'Infra', 2, UserRole::AGENT),
        ];

        $store->rolePermissions = [
            1 => ['ticket.create', 'ticket.view.own'],
            2 => ['ticket.view.all', 'ticket.work', 'ticket.assign', 'ticket.collaborate', 'ticket.approval.request'],
            4 => ['ticket.view.own', 'approval.decide'],
        ];

        $store->centers = [
            1 => new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT Service Desk', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now),
            2 => new ServiceCenter(id: 2, slug: 'infra', codePrefix: 'INF', name: 'Infrastruktur', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now),
            3 => new ServiceCenter(id: 3, slug: 'hr', codePrefix: 'HR', name: 'Personal / HR', isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now),
        ];
        $store->centerMembers = [
            1 => [2],
            2 => [9],
            3 => [8],
        ];

        $store->customGroups = [
            10 => new CustomGroup(id: 10, slug: 'security-board', name: 'Security-Board', description: 'Sicherheitsgremium', isActive: true, createdAt: $now, updatedAt: $now),
        ];
        $store->customGroupMembers = [
            10 => [6, 7],
        ];

        $store->positions = [
            20 => new OrgPosition(20, 'Abteilungsleitung', 'AL-01', null, 'Leitung', null, true, $now, $now),
            21 => new OrgPosition(21, 'Sachbearbeitung', 'SB-01', null, 'Sachbearbeitung', 20, true, $now, $now),
        ];
        $store->positionUsers = [
            20 => [new UserPosition(id: 1, userId: 4, positionId: 20, isPrimary: true, validFrom: '2025-01-01', validUntil: null, createdAt: $now, positionName: 'Abteilungsleitung', userName: 'Gisela Chefin')],
            21 => [new UserPosition(id: 2, userId: 1, positionId: 21, isPrimary: true, validFrom: '2025-01-01', validUntil: null, createdAt: $now, positionName: 'Sachbearbeitung', userName: 'Max Melder')],
        ];

        $store->tickets = [
            1 => new Ticket(
                id: 1,
                ticketNumber: 'INC#2026-12-12-0001',
                type: TicketType::INCIDENT,
                catalogItemId: null,
                catalogItemName: null,
                requesterId: 1,
                requesterName: 'Max Melder',
                requesterEmail: 'melder@example.test',
                requesterDepartment: 'Vertrieb',
                assignedAgentId: 2,
                assignedAgentName: 'Anna Agent',
                masterTicketId: null,
                title: 'ERP-Störung',
                description: 'Export bricht ab',
                category: 'ERP',
                status: TicketStatus::ASSIGNED,
                impact: Impact::MEDIUM,
                urgency: Urgency::MEDIUM,
                priority: Priority::P3_MEDIUM,
                customFields: null,
                resolutionSummary: null,
                resolvedAt: null,
                closedAt: null,
                version: 1,
                createdAt: $now,
                updatedAt: $now,
                serviceCenterId: 1,
                serviceCenterName: 'IT Service Desk',
            ),
            2 => new Ticket(
                id: 2,
                ticketNumber: 'SRQ#2026-12-12-0002',
                type: TicketType::SERVICE_REQUEST,
                catalogItemId: null,
                catalogItemName: null,
                requesterId: 1,
                requesterName: 'Max Melder',
                requesterEmail: 'melder@example.test',
                requesterDepartment: 'Vertrieb',
                assignedAgentId: 8,
                assignedAgentName: 'Hanna Personal',
                masterTicketId: null,
                title: 'Vertrauliche Personalangelegenheit',
                description: 'Streng vertraulich',
                category: 'Personal',
                status: TicketStatus::ASSIGNED,
                impact: Impact::LOW,
                urgency: Urgency::MEDIUM,
                priority: Priority::P4_LOW,
                customFields: null,
                resolutionSummary: null,
                resolvedAt: null,
                closedAt: null,
                version: 1,
                createdAt: $now,
                updatedAt: $now,
                serviceCenterId: 3,
                serviceCenterName: 'Personal / HR',
            ),
        ];

        $store->comments[1] = [
            new TicketComment(1, 1, 2, 'Anna Agent', UserRole::AGENT, 'Interne Bestandsnotiz', true, $now),
        ];
        $store->attachments[501] = new TicketAttachment(
            id: 501,
            ticketId: 1,
            commentId: 1,
            uploadedByUserId: 2,
            uploaderName: 'Anna Agent',
            originalFilename: 'debug-intern.log',
            storedUuidFilename: 'uuid-debug-intern.log',
            mimeType: 'text/plain',
            sizeBytes: 128,
            sha256Hash: str_repeat('a', 64),
            isInternal: true,
            createdAt: $now,
        );

        // In-Memory Repositories
        $userRepo = new class($pdo, $store) extends UserRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->s->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->s->rolePermissions[$roleId] ?? []; }
            public function findAllActive(): array { return array_values($this->s->users); }
        };

        $scRepo = new class($pdo, $store) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->s->centers[$id] ?? null; }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool {
                return in_array($userId, $this->s->centerMembers[$serviceCenterId] ?? [], true);
            }
            public function findCentersForUser(int $userId): array {
                $out = [];
                foreach ($this->s->centerMembers as $scId => $uids) {
                    if (in_array($userId, $uids, true) && isset($this->s->centers[$scId])) {
                        $out[] = $this->s->centers[$scId];
                    }
                }
                return $out;
            }
            public function findActiveCenters(): array { return array_values($this->s->centers); }
            public function findAssignedUserIds(int $serviceCenterId): array { return $this->s->centerMembers[$serviceCenterId] ?? []; }
            public function findAssignedCustomGroupIds(int $serviceCenterId): array { return []; }
        };

        $cgRepo = new class($pdo, $store) extends CustomGroupRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?CustomGroup { return $this->s->customGroups[$id] ?? null; }
            public function findMemberUserIds(int $groupId): array { return $this->s->customGroupMembers[$groupId] ?? []; }
        };

        $irmRepo = new class($pdo, $store) extends IrmRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findPositionById(int $id): ?OrgPosition { return $this->s->positions[$id] ?? null; }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array { return $this->s->positionUsers[$positionId] ?? []; }
            public function findPrimaryPositionForUser(int $userId): ?UserPosition {
                foreach ($this->s->positionUsers as $list) {
                    foreach ($list as $up) {
                        if ($up->userId === $userId && $up->isPrimary) {
                            return $up;
                        }
                    }
                }
                return null;
            }
            public function findUserPositions(int $userId, bool $onlyActive = true): array {
                $out = [];
                foreach ($this->s->positionUsers as $list) {
                    foreach ($list as $up) {
                        if ($up->userId === $userId) {
                            $out[] = $up;
                        }
                    }
                }
                return $out;
            }
            public function findSupervisorUserForPosition(int $positionId): ?User {
                $pos = $this->s->positions[$positionId] ?? null;
                if ($pos === null || $pos->supervisorPositionId === null) {
                    return null;
                }
                $holders = $this->s->positionUsers[$pos->supervisorPositionId] ?? [];
                return isset($holders[0]) ? ($this->s->users[$holders[0]->userId] ?? null) : null;
            }
        };

        $deputyRepo = new class($pdo, $store) extends UserDeputyRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function isDeputyFor(int $userId, int $deputyUserId, ?DateTimeImmutable $atUtc = null): bool {
                return in_array($deputyUserId, $this->s->deputies[$userId] ?? [], true);
            }
            public function findActiveDeputiesForUser(int $userId, ?DateTimeImmutable $atUtc = null): array { return []; }
        };

        $ldapRepo = new class($pdo) extends LdapGroupMappingRepository {
            public function findAll(): array { return []; }
        };

        $ticketRepo = new class($pdo, $store) extends TicketRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->s->tickets[$id] ?? null; }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                $all = $this->s->comments[$ticketId] ?? [];
                return $includeInternal ? $all : array_values(array_filter($all, static fn(TicketComment $c): bool => !$c->isInternal));
            }
            public function findAttachmentsByTicketId(int $ticketId, bool $includeInternal): array {
                $out = [];
                foreach ($this->s->attachments as $a) {
                    if ($a->ticketId === $ticketId && ($includeInternal || !$a->isInternal)) {
                        $out[] = $a;
                    }
                }
                return $out;
            }
            public function findAttachmentById(int $attachmentId): ?TicketAttachment {
                return $this->s->attachments[$attachmentId] ?? null;
            }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->nextId;
                $u = $this->s->users[$authorId] ?? null;
                $this->s->comments[$ticketId][] = new TicketComment(
                    id: $id,
                    ticketId: $ticketId,
                    authorId: $authorId,
                    authorName: $u?->fullName() ?? 'System',
                    authorRole: $u?->role ?? UserRole::AGENT,
                    body: $body,
                    isInternal: $isInternal,
                    createdAt: $nowUtc,
                );
                return $id;
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {}
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) {
                    return false;
                }
                $this->s->tickets[$ticketId] = new Ticket(
                    id: $t->id,
                    ticketNumber: $t->ticketNumber,
                    type: $t->type,
                    catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId,
                    requesterName: $t->requesterName,
                    requesterEmail: $t->requesterEmail,
                    requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName,
                    masterTicketId: $t->masterTicketId,
                    title: $t->title,
                    description: $t->description,
                    category: $t->category,
                    status: $newStatus,
                    impact: $t->impact,
                    urgency: $t->urgency,
                    priority: $t->priority,
                    customFields: $t->customFields,
                    resolutionSummary: $resolutionSummary,
                    resolvedAt: $resolvedAtUtc,
                    closedAt: $closedAtUtc,
                    version: $t->version + 1,
                    createdAt: $t->createdAt,
                    updatedAt: $nowUtc,
                    serviceCenterId: $t->serviceCenterId,
                    serviceCenterName: $t->serviceCenterName,
                );
                return true;
            }
        };

        $collabRepo = new class($pdo, $store) extends TicketCollaborationRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function insert(
                int $ticketId,
                TicketCollaborationTargetType $targetType,
                ?int $targetUserId,
                ?int $targetCustomGroupId,
                ?string $targetLdapGroupName,
                ?int $targetPositionId,
                ?int $targetServiceCenterId,
                string $requestNote,
                int $requestedByUserId,
                bool $confidentialAcknowledged,
                DateTimeImmutable $nowUtc,
            ): int {
                $id = ++$this->s->nextId;
                $this->s->collaborations[$id] = new TicketCollaboration(
                    id: $id,
                    ticketId: $ticketId,
                    targetType: $targetType,
                    targetUserId: $targetUserId,
                    targetUserName: $targetUserId !== null ? ($this->s->users[$targetUserId]?->fullName() ?? null) : null,
                    targetCustomGroupId: $targetCustomGroupId,
                    targetCustomGroupName: $targetCustomGroupId !== null ? ($this->s->customGroups[$targetCustomGroupId]?->name ?? null) : null,
                    targetLdapGroupName: $targetLdapGroupName,
                    targetPositionId: $targetPositionId,
                    targetPositionName: $targetPositionId !== null ? ($this->s->positions[$targetPositionId]?->name ?? null) : null,
                    targetServiceCenterId: $targetServiceCenterId,
                    targetServiceCenterName: $targetServiceCenterId !== null ? ($this->s->centers[$targetServiceCenterId]?->name ?? null) : null,
                    requestNote: $requestNote,
                    status: TicketCollaborationStatus::OPEN,
                    requestedByUserId: $requestedByUserId,
                    requestedByUserName: $this->s->users[$requestedByUserId]?->fullName(),
                    completedByUserId: null,
                    completedByUserName: null,
                    completionNote: null,
                    completedAt: null,
                    removedByUserId: null,
                    removedByUserName: null,
                    removalReason: null,
                    removedAt: null,
                    confidentialAcknowledged: $confidentialAcknowledged,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                );
                return $id;
            }
            public function findById(int $id): ?TicketCollaboration { return $this->s->collaborations[$id] ?? null; }
            public function findByTicketId(int $ticketId, bool $includeRemoved = true): array {
                $out = [];
                foreach ($this->s->collaborations as $c) {
                    if ($c->ticketId === $ticketId && ($includeRemoved || $c->status !== TicketCollaborationStatus::REMOVED)) {
                        $out[] = $c;
                    }
                }
                return $out;
            }
            public function hasOpenDuplicate(int $ticketId, TicketCollaborationTargetType $targetType, ?int $targetUserId, ?int $targetCustomGroupId, ?string $targetLdapGroupName, ?int $targetPositionId, ?int $targetServiceCenterId): bool {
                foreach ($this->s->collaborations as $c) {
                    if ($c->ticketId !== $ticketId || $c->status !== TicketCollaborationStatus::OPEN || $c->targetType !== $targetType) {
                        continue;
                    }
                    $match = match ($targetType) {
                        TicketCollaborationTargetType::USER           => $c->targetUserId === $targetUserId,
                        TicketCollaborationTargetType::CUSTOM_GROUP   => $c->targetCustomGroupId === $targetCustomGroupId,
                        TicketCollaborationTargetType::LDAP_GROUP     => $c->targetLdapGroupName === $targetLdapGroupName,
                        TicketCollaborationTargetType::IRM_POSITION   => $c->targetPositionId === $targetPositionId,
                        TicketCollaborationTargetType::SERVICE_CENTER => $c->targetServiceCenterId === $targetServiceCenterId,
                    };
                    if ($match) {
                        return true;
                    }
                }
                return false;
            }
            public function markCompleted(int $id, int $completedByUserId, ?string $completionNote, DateTimeImmutable $nowUtc): void {
                $c = $this->s->collaborations[$id];
                $this->s->collaborations[$id] = new TicketCollaboration(
                    id: $c->id, ticketId: $c->ticketId, targetType: $c->targetType,
                    targetUserId: $c->targetUserId, targetUserName: $c->targetUserName,
                    targetCustomGroupId: $c->targetCustomGroupId, targetCustomGroupName: $c->targetCustomGroupName,
                    targetLdapGroupName: $c->targetLdapGroupName, targetPositionId: $c->targetPositionId,
                    targetPositionName: $c->targetPositionName, targetServiceCenterId: $c->targetServiceCenterId,
                    targetServiceCenterName: $c->targetServiceCenterName, requestNote: $c->requestNote,
                    status: TicketCollaborationStatus::COMPLETED, requestedByUserId: $c->requestedByUserId,
                    requestedByUserName: $c->requestedByUserName, completedByUserId: $completedByUserId,
                    completedByUserName: $this->s->users[$completedByUserId]?->fullName(), completionNote: $completionNote,
                    completedAt: $nowUtc, removedByUserId: null, removedByUserName: null, removalReason: null, removedAt: null,
                    confidentialAcknowledged: $c->confidentialAcknowledged, createdAt: $c->createdAt, updatedAt: $nowUtc,
                );
            }
            public function markRemoved(int $id, int $removedByUserId, ?string $removalReason, DateTimeImmutable $nowUtc): void {
                $c = $this->s->collaborations[$id];
                $this->s->collaborations[$id] = new TicketCollaboration(
                    id: $c->id, ticketId: $c->ticketId, targetType: $c->targetType,
                    targetUserId: $c->targetUserId, targetUserName: $c->targetUserName,
                    targetCustomGroupId: $c->targetCustomGroupId, targetCustomGroupName: $c->targetCustomGroupName,
                    targetLdapGroupName: $c->targetLdapGroupName, targetPositionId: $c->targetPositionId,
                    targetPositionName: $c->targetPositionName, targetServiceCenterId: $c->targetServiceCenterId,
                    targetServiceCenterName: $c->targetServiceCenterName, requestNote: $c->requestNote,
                    status: TicketCollaborationStatus::REMOVED, requestedByUserId: $c->requestedByUserId,
                    requestedByUserName: $c->requestedByUserName, completedByUserId: $c->completedByUserId,
                    completedByUserName: $c->completedByUserName, completionNote: $c->completionNote,
                    completedAt: $c->completedAt, removedByUserId: $removedByUserId,
                    removedByUserName: $this->s->users[$removedByUserId]?->fullName(), removalReason: $removalReason, removedAt: $nowUtc,
                    confidentialAcknowledged: $c->confidentialAcknowledged, createdAt: $c->createdAt, updatedAt: $nowUtc,
                );
            }
        };

        $cmdbRepo = new class($pdo, $store) extends CmdbRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function nextApprovalStepNumber(int $ticketId): int {
                $max = 0;
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId && $a->stepNumber > $max) {
                        $max = $a->stepNumber;
                    }
                }
                return $max + 1;
            }
            public function insertAdhocApproval(
                int $ticketId,
                int $stepNumber,
                ?int $approverId,
                string $roleSlug,
                ApprovalStatus $status,
                string $approverSource,
                ?int $deputyUserId,
                ?int $positionId,
                ?int $customGroupId,
                ?string $ldapGroupName,
                string $title,
                string $requestReason,
                int $requestedByUserId,
                int $requiredApprovalsCount = 1,
                bool $confidentialAcknowledged = false,
                ?DateTimeImmutable $createdAtUtc = null,
            ): int {
                $id = ++$this->s->nextId;
                $this->s->approvals[$id] = new TicketApproval(
                    id: $id,
                    ticketId: $ticketId,
                    stepNumber: $stepNumber,
                    approverId: $approverId,
                    approverName: $approverId !== null ? ($this->s->users[$approverId]?->fullName() ?? null) : null,
                    roleSlug: $roleSlug,
                    status: $status,
                    comment: null,
                    decidedAt: null,
                    createdAt: $createdAtUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    approverSource: $approverSource,
                    deputyUserId: $deputyUserId,
                    deputyName: $deputyUserId !== null ? ($this->s->users[$deputyUserId]?->fullName() ?? null) : null,
                    positionId: $positionId,
                    positionName: $positionId !== null ? ($this->s->positions[$positionId]?->name ?? null) : null,
                    customGroupId: $customGroupId,
                    customGroupName: $customGroupId !== null ? ($this->s->customGroups[$customGroupId]?->name ?? null) : null,
                    ldapGroupName: $ldapGroupName,
                    isAdhoc: true,
                    title: $title,
                    requestReason: $requestReason,
                    requestedByUserId: $requestedByUserId,
                    requestedByName: $this->s->users[$requestedByUserId]?->fullName(),
                    requiredApprovalsCount: $requiredApprovalsCount,
                    approvedVotesCount: 0,
                    votes: [],
                    confidentialAcknowledged: $confidentialAcknowledged,
                );
                return $id;
            }
            public function findApprovalById(int $id): ?TicketApproval {
                $a = $this->s->approvals[$id] ?? null;
                return $a?->withVotes($this->s->votes[$id] ?? []);
            }
            public function findApprovalsByTicketId(int $ticketId): array {
                $out = [];
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId) {
                        $out[] = $a->withVotes($this->s->votes[$a->id] ?? []);
                    }
                }
                return $out;
            }
            public function findAllPendingApprovals(): array {
                $out = [];
                foreach ($this->s->approvals as $a) {
                    if ($a->status === ApprovalStatus::PENDING) {
                        $out[] = $a->withVotes($this->s->votes[$a->id] ?? []);
                    }
                }
                return $out;
            }
            public function hasPendingApprovalsForTicket(int $ticketId): bool {
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId && $a->status === ApprovalStatus::PENDING) {
                        return true;
                    }
                }
                return false;
            }
            public function insertApprovalVote(int $approvalId, int $voterUserId, ApprovalStatus $decision, ?string $comment, bool $isDeputyDecision, ?string $deputyType, DateTimeImmutable $decidedAtUtc, bool $isOverride = false): int {
                $id = ++$this->s->nextId;
                $this->s->votes[$approvalId][] = new TicketApprovalVote(
                    id: $id,
                    approvalId: $approvalId,
                    voterUserId: $voterUserId,
                    voterName: $this->s->users[$voterUserId]?->fullName(),
                    decision: $decision,
                    comment: $comment,
                    isDeputyDecision: $isDeputyDecision,
                    deputyType: $deputyType,
                    decidedAt: $decidedAtUtc,
                    isOverride: $isOverride,
                );
                return $id;
            }
            public function hasUserVotedOnApproval(int $approvalId, int $userId): bool {
                foreach ($this->s->votes[$approvalId] ?? [] as $v) {
                    if ($v->voterUserId === $userId) {
                        return true;
                    }
                }
                return false;
            }
            public function updateApprovalDecision(int $approvalId, ApprovalStatus $status, ?string $comment, ?int $approverId, DateTimeImmutable $decidedAtUtc, ?int $decidedByUserId = null, bool $isOverride = false): void {
                $a = $this->s->approvals[$approvalId];
                $this->s->approvals[$approvalId] = new TicketApproval(
                    id: $a->id, ticketId: $a->ticketId, stepNumber: $a->stepNumber,
                    approverId: $a->approverId, approverName: $a->approverName, roleSlug: $a->roleSlug,
                    status: $status, comment: $comment, decidedAt: $decidedAtUtc, createdAt: $a->createdAt,
                    approverSource: $a->approverSource, deputyUserId: $a->deputyUserId, deputyName: $a->deputyName,
                    decidedByUserId: $decidedByUserId, decidedByName: $decidedByUserId !== null ? ($this->s->users[$decidedByUserId]?->fullName() ?? null) : null,
                    positionId: $a->positionId, positionName: $a->positionName,
                    customGroupId: $a->customGroupId, customGroupName: $a->customGroupName, ldapGroupName: $a->ldapGroupName,
                    isAdhoc: $a->isAdhoc, title: $a->title, requestReason: $a->requestReason,
                    requestedByUserId: $a->requestedByUserId, requestedByName: $a->requestedByName,
                    requiredApprovalsCount: $a->requiredApprovalsCount, approvedVotesCount: $a->approvedVotesCount,
                    votes: $this->s->votes[$approvalId] ?? [], confidentialAcknowledged: $a->confidentialAcknowledged,
                    isOverride: $isOverride,
                );
            }
            public function cancelApproval(int $approvalId, int $cancelledByUserId, string $reason, DateTimeImmutable $cancelledAtUtc): void {
                $a = $this->s->approvals[$approvalId];
                $this->s->approvals[$approvalId] = new TicketApproval(
                    id: $a->id, ticketId: $a->ticketId, stepNumber: $a->stepNumber,
                    approverId: $a->approverId, approverName: $a->approverName, roleSlug: $a->roleSlug,
                    status: ApprovalStatus::CANCELLED, comment: $a->comment, decidedAt: $a->decidedAt, createdAt: $a->createdAt,
                    approverSource: $a->approverSource, deputyUserId: $a->deputyUserId, deputyName: $a->deputyName,
                    decidedByUserId: $a->decidedByUserId, decidedByName: $a->decidedByName,
                    positionId: $a->positionId, positionName: $a->positionName,
                    customGroupId: $a->customGroupId, customGroupName: $a->customGroupName, ldapGroupName: $a->ldapGroupName,
                    isAdhoc: $a->isAdhoc, title: $a->title, requestReason: $a->requestReason,
                    requestedByUserId: $a->requestedByUserId, requestedByName: $a->requestedByName,
                    requiredApprovalsCount: $a->requiredApprovalsCount, approvedVotesCount: $a->approvedVotesCount,
                    votes: $this->s->votes[$approvalId] ?? [],
                    cancelledByUserId: $cancelledByUserId,
                    cancelledByName: $this->s->users[$cancelledByUserId]?->fullName(),
                    cancellationReason: $reason,
                    cancelledAt: $cancelledAtUtc,
                    confidentialAcknowledged: $a->confidentialAcknowledged,
                );
            }
        };

        $workflowRepo = new class($pdo, $store) extends WorkflowRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function findByTicketId(int $ticketId): array {
                $out = [];
                foreach ($this->s->workflowSteps as $ws) {
                    if ($ws->ticketId === $ticketId) {
                        $out[] = $ws;
                    }
                }
                return $out;
            }
            public function findByLinkedEntity(string $entityType, int $entityId): ?TicketWorkflowStep {
                foreach ($this->s->workflowSteps as $ws) {
                    if ($ws->linkedEntityType === $entityType && $ws->linkedEntityId === $entityId) {
                        return $ws;
                    }
                }
                return null;
            }
        };

        $slaRepo = new class($pdo, $store) extends SlaRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->queuedMails[] = $dto;
                return count($this->s->queuedMails);
            }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findActiveProfileByPriority(Priority $priority): ?\App\Models\SlaProfile { return null; }
            public function findProfileById(int $id): ?\App\Models\SlaProfile { return null; }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
        };

        $auditRepo = new class($pdo, $store) extends AuditLogRepository {
            public function __construct(PDO $pdo, private F077Store $s) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->auditLogs[] = ['action' => $dto->action, 'entityType' => $dto->entityType, 'entityId' => $dto->entityId];
                return count($this->s->auditLogs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $dispatcher = new EventDispatcher();

        $collabService = new TicketCollaborationService(
            pdo:                        $pdo,
            collaborationRepository:    $collabRepo,
            ticketRepository:           $ticketRepo,
            userRepository:             $userRepo,
            auditLogger:                $auditLogger,
            eventDispatcher:            $dispatcher,
            clock:                      $clock,
            serviceCenterRepository:    $scRepo,
            customGroupRepository:      $cgRepo,
            irmRepository:              $irmRepo,
            ldapGroupMappingRepository: $ldapRepo,
        );

        $approvalService = new ApprovalWorkflowService(
            pdo:                        $pdo,
            cmdbRepository:             $cmdbRepo,
            ticketRepository:           $ticketRepo,
            auditLogger:                $auditLogger,
            clock:                      $clock,
            eventDispatcher:            $dispatcher,
            workflowRepository:         $workflowRepo,
            slaRepository:              $slaRepo,
            deputyRepository:           $deputyRepo,
            irmRepository:              $irmRepo,
            customGroupRepository:      $cgRepo,
            ldapGroupMappingRepository: $ldapRepo,
            userRepository:             $userRepo,
            serviceCenterRepository:    $scRepo,
        );

        $mailListener = new QueueNotificationMailListener(
            slaRepository:           $slaRepo,
            userRepository:          $userRepo,
            collaborationService:    $collabService,
            approvalWorkflowService: $approvalService,
        );
        $dispatcher->listen(TicketCollaborationAddedEvent::class, $mailListener);
        $dispatcher->listen(TicketCollaborationCompletedEvent::class, $mailListener);
        $dispatcher->listen(ApprovalRequestedEvent::class, $mailListener);
        $dispatcher->listen(ApprovalDecidedEvent::class, $mailListener);

        $tmpAttachDir = sys_get_temp_dir() . '/serviceanker_f077_test_attachments';
        if (!is_dir($tmpAttachDir)) {
            @mkdir($tmpAttachDir, 0775, true);
        }
        @file_put_contents($tmpAttachDir . '/uuid-debug-intern.log', 'internal log payload');

        $slaCalc = new SlaCalculatorService($clock, $slaRepo, $ticketRepo, $userRepo, $auditLogger, $pdo);
        $ticketService = new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:          new PriorityMatrixService($slaCalc, $clock, $slaRepo, $auditLogger),
            slaCalculator:           $slaCalc,
            attachmentService:       new AttachmentService($ticketRepo, $clock, $tmpAttachDir),
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            serviceCenterRepository: $scRepo,
            cmdbRepository:          $cmdbRepo,
            approvalWorkflowService: $approvalService,
            collaborationService:    $collabService,
        );

        return [
            'store'           => $store,
            'collabService'   => $collabService,
            'approvalService' => $approvalService,
            'ticketService'   => $ticketService,
        ];
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }
}
