<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveDeploymentTypeDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\ApprovalStatus;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Events\Listeners\ChangeTicketApprovalListener;
use App\Events\TicketApprovalRejectedEvent;
use App\Events\TicketFullyApprovedEvent;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeRequestDetail;
use App\Models\ConfigurationItem;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceIncidentBroadcast;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketAssetLink;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\WorkflowRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\ChangeManagementService;
use App\Services\PriorityMatrixService;
use App\Services\ServiceCatalogValidator;
use App\Services\TemplateManagementService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockChangePdo')) {
    final class MockChangePdo extends PDO
    {
        public int $beginCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

/**
 * Unit-Test-Suite für Feature 018:
 * Vollwertiges Change Management (Change Enablement):
 * Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender.
 */
final class EnterpriseChangeManagementTest
{
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-10-25 10:00:00');
            }
        };
    }

    public function runAll(): void
    {
        echo "Starte Tests für Feature 018 (Enterprise Change Management)...\n";

        $this->testChangeDomainEnums();
        $this->testDeploymentTypeCrudAndAuditLogging();
        $this->testEitherOrTargetValidation();
        $this->testChangeTemplateCreationAndWorkflowIntegration();
        $this->testEmergencyPatchFastTrack();
        $this->testStandardChangePreAuthorized();
        $this->testNormalCabChangeAndApprovalEventCoupling();
        $this->testConflictDetectionAndCalendarEntries();
        $this->testPhaseAdvancementCmdbMaintenanceAndPirReview();
        $this->testMigration030FilesExistAcrossAllDialects();

        echo "[OK] EnterpriseChangeManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    public function testChangeDomainEnums(): void
    {
        $this->assertSame('Release', ChangeCategory::RELEASE->label());
        $this->assertSame('Update', ChangeCategory::UPDATE->label());
        $this->assertSame('Wartung', ChangeCategory::MAINTENANCE->label());
        $this->assertSame('Notfallpatch', ChangeCategory::EMERGENCY_PATCH->label());

        $this->assertFalse(ChangeCategory::RELEASE->allowsFastTrack());
        $this->assertFalse(ChangeCategory::UPDATE->allowsFastTrack());
        $this->assertFalse(ChangeCategory::MAINTENANCE->allowsFastTrack());
        $this->assertTrue(ChangeCategory::EMERGENCY_PATCH->allowsFastTrack());

        $this->assertSame('CMDB-Assets (1..n)', ChangeTargetType::CMDB_ASSETS->label());
        $this->assertSame('Ausbringungstyp', ChangeTargetType::DEPLOYMENT_TYPE->label());

        $this->assertSame('Kritisch', ChangeRiskLevel::CRITICAL->label());
        $this->assertSame('badge-danger', ChangeRiskLevel::CRITICAL->badgeClass());

        $this->assertSame(TicketStatus::NEW, ChangePhase::CAB_REVIEW->correspondingTicketStatus());
        $this->assertSame(TicketStatus::ASSIGNED, ChangePhase::SCHEDULED->correspondingTicketStatus());
        $this->assertSame(TicketStatus::IN_PROGRESS, ChangePhase::IMPLEMENTING->correspondingTicketStatus());
        $this->assertSame(TicketStatus::RESOLVED, ChangePhase::COMPLETED->correspondingTicketStatus());
        $this->assertSame(TicketStatus::CLOSED, ChangePhase::CANCELLED->correspondingTicketStatus());

        $this->assertTrue(ChangePhase::SCHEDULED->isActiveForConflict());
        $this->assertTrue(ChangePhase::IMPLEMENTING->isActiveForConflict());
        $this->assertFalse(ChangePhase::COMPLETED->isActiveForConflict());
        $this->assertFalse(ChangePhase::CANCELLED->isActiveForConflict());

        $this->assertSame('Erfolgreich durchgeführt', ChangeOutcome::SUCCESSFUL->label());
        $this->assertSame('Fehlgeschlagen (Rollback durchgeführt)', ChangeOutcome::FAILED_ROLLED_BACK->label());
    }

    public function testDeploymentTypeCrudAndAuditLogging(): void
    {
        $env = $this->createTestEnvironment();
        $service = $env['service'];
        $auditLogs = &$env['auditLogs'];

        $created = $service->createDeploymentType(
            new SaveDeploymentTypeDto(
                name:                 'Intune Software-Rollout',
                slug:                 '',
                description:          'Paketierte Clients via Intune',
                icon:                 'package',
                defaultRiskLevel:     ChangeRiskLevel::MEDIUM,
                requiresCabByDefault: false,
                sortOrder:            10,
                isActive:             true,
            ),
            actorUserId: 1
        );

        $this->assertSame('intune-software-rollout', $created->slug);
        $this->assertSame('Intune Software-Rollout', $created->name);
        $this->assertTrue($created->isActive);
        $this->assertSame(1, count($auditLogs));
        $this->assertSame('change_deployment_type', $auditLogs[0]->entityType);
        $this->assertSame('created', $auditLogs[0]->action);

        // Duplikat-Schlüssel muss ConflictException werfen
        $conflictThrown = false;
        try {
            $service->createDeploymentType(
                new SaveDeploymentTypeDto(
                    name: 'Anderer Name',
                    slug: 'intune-software-rollout',
                    description: null,
                ),
                actorUserId: 1
            );
        } catch (ConflictException) {
            $conflictThrown = true;
        }
        $this->assertTrue($conflictThrown, 'Doppelter Deployment-Type-Slug muss ConflictException auslösen.');

        // Update & Toggle
        $updated = $service->updateDeploymentType(
            $created->id,
            new SaveDeploymentTypeDto(
                name:                 'Intune & SCCM Rollout',
                slug:                 'intune-software-rollout',
                description:          'Aktualisiert',
                icon:                 'package',
                defaultRiskLevel:     ChangeRiskLevel::HIGH,
                requiresCabByDefault: true,
                sortOrder:            15,
                isActive:             true,
            ),
            actorUserId: 1
        );
        $this->assertSame('Intune & SCCM Rollout', $updated->name);
        $this->assertSame(ChangeRiskLevel::HIGH, $updated->defaultRiskLevel);
        $this->assertTrue($updated->requiresCabByDefault);

        $toggled = $service->toggleDeploymentType($created->id, actorUserId: 1);
        $this->assertFalse($toggled->isActive);
    }

    public function testEitherOrTargetValidation(): void
    {
        $env = $this->createTestEnvironment();
        $service = $env['service'];

        // 1. Zieltyp CMDB_ASSETS, aber keine Assets übergeben -> ValidationException
        $thrownCmdb = false;
        try {
            $service->createChangeRequest($this->buildChangeDto([
                'targetType'    => ChangeTargetType::CMDB_ASSETS,
                'affectedCiIds' => [],
            ]));
        } catch (ValidationException $e) {
            $thrownCmdb = isset($e->errors()['affected_ci_ids']);
        }
        $this->assertTrue($thrownCmdb, 'CMDB_ASSETS ohne gültige CI-IDs muss abgelehnt werden.');

        // 2. Zieltyp DEPLOYMENT_TYPE, aber keine deploymentTypeId -> ValidationException
        $thrownDep = false;
        try {
            $service->createChangeRequest($this->buildChangeDto([
                'targetType'       => ChangeTargetType::DEPLOYMENT_TYPE,
                'affectedCiIds'    => [],
                'deploymentTypeId' => null,
            ]));
        } catch (ValidationException $e) {
            $thrownDep = isset($e->errors()['deployment_type_id']);
        }
        $this->assertTrue($thrownDep, 'DEPLOYMENT_TYPE ohne gültigen Ausbringungstyp muss abgelehnt werden.');

        // 3. Gültiger Change mit 2 CMDB-Assets (1..n)
        $resCmdb = $service->createChangeRequest($this->buildChangeDto([
            'targetType'    => ChangeTargetType::CMDB_ASSETS,
            'affectedCiIds' => [101, 102],
        ]));
        $this->assertTrue($resCmdb['detail']->targetsCmdbAssets());
        $this->assertNull($resCmdb['detail']->deploymentTypeId);
        $this->assertSame(2, count($env['cmdbRepo']->findAssetsByTicketId($resCmdb['ticket']->id)));

        // 4. Gültiger Change mit Ausbringungstyp
        $resDep = $service->createChangeRequest($this->buildChangeDto([
            'targetType'       => ChangeTargetType::DEPLOYMENT_TYPE,
            'affectedCiIds'    => [101], // wird bei DEPLOYMENT_TYPE ignoriert
            'deploymentTypeId' => 1,
        ]));
        $this->assertTrue($resDep['detail']->targetsDeploymentType());
        $this->assertSame(1, $resDep['detail']->deploymentTypeId);
        $this->assertSame(0, count($env['cmdbRepo']->findAssetsByTicketId($resDep['ticket']->id)));
    }

    public function testChangeTemplateCreationAndWorkflowIntegration(): void
    {
        $env = $this->createTestEnvironment();
        $templateService = $env['templateService'];
        $changeService   = $env['service'];

        $tpl = $templateService->createTemplate(
            new SaveTicketTemplateDto(
                name:                    'Firewall-Regelwerk Update',
                slug:                    'change-firewall-update',
                templateType:            TicketType::CHANGE,
                category:                'Netzwerk & Sicherheit',
                description:             'Geplante Änderung am zentralen Firewall-Regelwerk',
                fields:                  [
                    new CustomFieldDefinitionDto(
                        key:      'rule_id',
                        label:    'Regel-ID',
                        type:     CustomFieldType::TEXT,
                        required: true,
                    ),
                ],
                defaultImpact:           Impact::HIGH,
                defaultUrgency:          Urgency::MEDIUM,
                requiresApproval:        true,
                workflowDefinition:      [
                    'steps' => [
                        [
                            'step_number'             => 1,
                            'step_key'                => 'sec_review',
                            'name'                    => 'IT-Security Freigabe',
                            'step_type'               => 'approval',
                            'approver_source'         => 'role',
                            'role_slug'               => 'approver',
                            'depends_on'              => [],
                            'is_visible_to_requester' => true,
                        ],
                    ],
                ],
                defaultChangeCategory:   ChangeCategory::UPDATE,
                defaultTargetType:       ChangeTargetType::CMDB_ASSETS,
                defaultRiskLevel:        ChangeRiskLevel::HIGH,
                defaultRollbackTemplate: 'Altes Regelwerk-Backup aus Git wiederherstellen.',
                defaultTestPlanTemplate: 'Verbindungstests auf Ziel-Ports durchführen.',
            ),
            actorUserId: 1
        );

        $this->assertSame(TicketType::CHANGE, $tpl->templateType);
        $this->assertSame(ChangeCategory::UPDATE, $tpl->defaultChangeCategory);
        $this->assertSame(ChangeRiskLevel::HIGH, $tpl->defaultRiskLevel);
        $this->assertSame('Altes Regelwerk-Backup aus Git wiederherstellen.', $tpl->defaultRollbackTemplate);

        // Change mit dieser Vorlage anlegen -> validiert CustomField 'rule_id' und startet den Vorlagen-DAG-Workflow
        $result = $changeService->createChangeRequest($this->buildChangeDto([
            'catalogItemId' => $tpl->id,
            'customFields'  => ['rule_id' => 'FW-RULE-2026-99'],
            'affectedCiIds' => [101],
        ]));

        $this->assertSame('FW-RULE-2026-99', $result['ticket']->customFields['rule_id'] ?? null);
        $this->assertSame(ChangePhase::CAB_REVIEW, $result['detail']->changePhase);

        $wfSteps = $env['workflowRepo']->findStepsByTicketId($result['ticket']->id);
        $this->assertSame(1, count($wfSteps));
        $this->assertSame('sec_review', $wfSteps[0]->stepKey);
        $this->assertSame(WorkflowStepStatus::IN_PROGRESS, $wfSteps[0]->status);
    }

    public function testEmergencyPatchFastTrack(): void
    {
        $env = $this->createTestEnvironment();
        $service = $env['service'];

        // Ohne Begründung muss Fast-Track fehlschlagen
        $thrown = false;
        try {
            $service->createChangeRequest($this->buildChangeDto([
                'changeCategory'         => ChangeCategory::EMERGENCY_PATCH,
                'isEmergencyFastTrack'   => true,
                'emergencyJustification' => 'zu kurz',
            ]));
        } catch (ValidationException $e) {
            $thrown = isset($e->errors()['emergency_justification']);
        }
        $this->assertTrue($thrown, 'Fast-Track ohne ausreichende Notfallbegründung muss ValidationException werfen.');

        // Mit gültiger Begründung -> startet direkt in IMPLEMENTING (TicketStatus::IN_PROGRESS)
        $res = $service->createChangeRequest($this->buildChangeDto([
            'changeCategory'         => ChangeCategory::EMERGENCY_PATCH,
            'isEmergencyFastTrack'   => true,
            'emergencyJustification' => 'Aktiv ausgenutzte Zero-Day-Schwachstelle CVE-2026-9999 auf Produktiv-Gateway.',
            'requiresDowntime'       => true,
            'affectedCiIds'          => [101],
        ]));

        $this->assertSame(ChangePhase::IMPLEMENTING, $res['detail']->changePhase);
        $this->assertSame(TicketStatus::IN_PROGRESS, $res['ticket']->status);
        $this->assertNotNull($res['detail']->actualStartAt);

        // Verknüpftes CMDB-Asset 101 wurde sofort auf MAINTENANCE geschaltet
        $ci101 = $env['cmdbRepo']->findById(101);
        $this->assertSame(CiStatus::MAINTENANCE, $ci101?->status);

        // Einstufige Eil-/Nachtrags-Freigabe wurde angelegt
        $approvals = $env['cmdbRepo']->findApprovalsByTicketId($res['ticket']->id);
        $this->assertSame(1, count($approvals));
        $this->assertSame('teamlead', $approvals[0]->roleSlug);
    }

    public function testStandardChangePreAuthorized(): void
    {
        $env = $this->createTestEnvironment();
        $templateService = $env['templateService'];
        $changeService   = $env['service'];

        $stdTpl = $templateService->createTemplate(
            new SaveTicketTemplateDto(
                name:                  'Routine-Wartung',
                slug:                  'routine-wartung',
                templateType:          TicketType::CHANGE,
                category:              'Betrieb',
                description:           'Vorautorisierte Routine-Wartung',
                requiresApproval:      false,
                defaultChangeCategory: ChangeCategory::MAINTENANCE,
                defaultRiskLevel:      ChangeRiskLevel::LOW,
            ),
            actorUserId: 1
        );

        $res = $changeService->createChangeRequest($this->buildChangeDto([
            'catalogItemId'            => $stdTpl->id,
            'changeCategory'           => ChangeCategory::MAINTENANCE,
            'riskLevel'                => ChangeRiskLevel::LOW,
            'publishMaintenanceWindow' => true,
            'monitoredServiceId'       => 1,
        ]));

        // Startet direkt in SCHEDULED (TicketStatus::ASSIGNED) ohne Genehmigungsschritte
        $this->assertSame(ChangePhase::SCHEDULED, $res['detail']->changePhase);
        $this->assertSame(TicketStatus::ASSIGNED, $res['ticket']->status);
        $this->assertSame(0, count($env['cmdbRepo']->findApprovalsByTicketId($res['ticket']->id)));
        $this->assertNotNull($res['detail']->broadcastId, 'Standard-Change mit publishMaintenanceWindow erzeugt sofort ein geplantes Wartungsfenster.');
    }

    public function testNormalCabChangeAndApprovalEventCoupling(): void
    {
        $env = $this->createTestEnvironment();
        $service  = $env['service'];
        $listener = new ChangeTicketApprovalListener($service);

        $res = $service->createChangeRequest($this->buildChangeDto([
            'changeCategory'           => ChangeCategory::RELEASE,
            'riskLevel'                => ChangeRiskLevel::HIGH,
            'publishMaintenanceWindow' => true,
            'monitoredServiceId'       => 1,
        ]));

        $ticketId = $res['ticket']->id;
        $this->assertSame(ChangePhase::CAB_REVIEW, $res['detail']->changePhase);
        $this->assertNull($res['detail']->broadcastId);

        // Simuliere vollständige Freigabe über TicketFullyApprovedEvent
        $listener->handle(new TicketFullyApprovedEvent(
            ticketId:        $ticketId,
            decidedByUserId: 2,
            occurredAt:      $this->clock->now(),
        ));

        $updatedDetail = $service->getChangeDetailForTicket($ticketId);
        $updatedTicket = $env['ticketRepo']->findById($ticketId);

        $this->assertSame(ChangePhase::SCHEDULED, $updatedDetail?->changePhase);
        $this->assertSame(TicketStatus::ASSIGNED, $updatedTicket?->status);
        $this->assertNotNull($updatedDetail?->broadcastId, 'Nach CAB-Freigabe muss automatisch das Wartungsfenster auf der Status-Page angelegt werden.');
    }

    public function testConflictDetectionAndCalendarEntries(): void
    {
        $env = $this->createTestEnvironment();
        $service = $env['service'];

        // Change 1: 2026-10-26 20:00 bis 22:00 auf Asset #101
        $c1 = $service->createChangeRequest($this->buildChangeDto([
            'title'          => 'Datenbank-Patch Primärknoten',
            'targetType'     => ChangeTargetType::CMDB_ASSETS,
            'affectedCiIds'  => [101],
            'plannedStartAt' => new DateTimeImmutable('2026-10-26 20:00:00'),
            'plannedEndAt'   => new DateTimeImmutable('2026-10-26 22:00:00'),
        ]));
        $this->assertSame(0, count($c1['conflicts']));

        // Change 2: Überlappendes Zeitfenster (21:00 bis 23:00) auf demselben Asset #101 -> Konflikt!
        $c2 = $service->createChangeRequest($this->buildChangeDto([
            'title'          => 'Storage-Firmware-Update',
            'targetType'     => ChangeTargetType::CMDB_ASSETS,
            'affectedCiIds'  => [101, 102],
            'plannedStartAt' => new DateTimeImmutable('2026-10-26 21:00:00'),
            'plannedEndAt'   => new DateTimeImmutable('2026-10-26 23:00:00'),
        ]));
        $this->assertSame(1, count($c2['conflicts']));
        $this->assertSame($c1['ticket']->ticketNumber, $c2['conflicts'][0]['ticket']->ticketNumber);

        // Kalender-Abfrage markiert beide Changes gegenseitig als kollidierend
        $calEntries = $service->getCalendarEntries(
            fromUtc: new DateTimeImmutable('2026-10-01 00:00:00'),
            toUtc:   new DateTimeImmutable('2026-10-31 23:59:59'),
        );
        $this->assertSame(2, count($calEntries));
        $this->assertTrue(in_array($c2['ticket']->ticketNumber, $calEntries[0]['conflicts_with'], true));
        $this->assertTrue(in_array($c1['ticket']->ticketNumber, $calEntries[1]['conflicts_with'], true));
    }

    public function testPhaseAdvancementCmdbMaintenanceAndPirReview(): void
    {
        $env = $this->createTestEnvironment();
        $service = $env['service'];

        $created = $service->createChangeRequest($this->buildChangeDto([
            'targetType'               => ChangeTargetType::CMDB_ASSETS,
            'affectedCiIds'            => [102],
            'publishMaintenanceWindow' => true,
        ]));
        $ticketId = $created['ticket']->id;

        // Freigabe -> SCHEDULED
        $service->onTicketFullyApproved($ticketId, actorUserId: 2);
        $ticket = $env['ticketRepo']->findById($ticketId);

        // 1. SCHEDULED -> IMPLEMENTING (schaltet Asset #102 auf MAINTENANCE)
        $detailImpl = $service->advanceChangePhase(new AdvanceChangePhaseDto(
            ticketId:               $ticketId,
            actorUserId:            1,
            actorRoleSlug:          'agent',
            targetPhase:            ChangePhase::IMPLEMENTING,
            expectedVersion:        $ticket->version,
            setCiMaintenanceStatus: true,
        ));
        $this->assertSame(ChangePhase::IMPLEMENTING, $detailImpl->changePhase);
        $this->assertSame(CiStatus::MAINTENANCE, $env['cmdbRepo']->findById(102)?->status);

        // 2. Versuch COMPLETED ohne PIR-Bericht -> ValidationException
        $ticket = $env['ticketRepo']->findById($ticketId);
        $pirValidationThrown = false;
        try {
            $service->advanceChangePhase(new AdvanceChangePhaseDto(
                ticketId:        $ticketId,
                actorUserId:     1,
                actorRoleSlug:   'agent',
                targetPhase:     ChangePhase::COMPLETED,
                expectedVersion: $ticket->version,
                outcome:         ChangeOutcome::SUCCESSFUL,
                pirSummary:      '',
            ));
        } catch (ValidationException) {
            $pirValidationThrown = true;
        }
        $this->assertTrue($pirValidationThrown, 'Abschluss ohne PIR-Zusammenfassung muss abgelehnt werden.');

        // 3. Gültiger Abschluss mit Outcome & PIR -> setzt Asset #102 wieder auf OPERATIONAL und schließt Wartungsfenster
        $detailDone = $service->advanceChangePhase(new AdvanceChangePhaseDto(
            ticketId:        $ticketId,
            actorUserId:     1,
            actorRoleSlug:   'agent',
            targetPhase:     ChangePhase::COMPLETED,
            expectedVersion: $ticket->version,
            outcome:         ChangeOutcome::SUCCESSFUL,
            pirSummary:      'Update erfolgreich eingespielt, alle Funktionstests bestanden.',
        ));
        $this->assertSame(ChangePhase::COMPLETED, $detailDone->changePhase);
        $this->assertSame(ChangeOutcome::SUCCESSFUL, $detailDone->outcome);
        $this->assertSame(CiStatus::OPERATIONAL, $env['cmdbRepo']->findById(102)?->status);
        $this->assertSame(TicketStatus::RESOLVED, $env['ticketRepo']->findById($ticketId)?->status);
    }

    public function testMigration030FilesExistAcrossAllDialects(): void
    {
        $root = dirname(__DIR__, 2);
        $paths = [
            $root . '/database/migrations/030_create_enterprise_change_management.sql',
            $root . '/database/migrations/mysql/030_create_enterprise_change_management.sql',
            $root . '/database/migrations/pgsql/030_create_enterprise_change_management.sql',
            $root . '/database/migrations/sqlsrv/030_create_enterprise_change_management.sql',
        ];

        foreach ($paths as $path) {
            $this->assertTrue(is_file($path), "Migrationsdatei muss existieren: {$path}");
            $content = (string) file_get_contents($path);
            $this->assertTrue(str_contains($content, 'change_deployment_types'), "change_deployment_types fehlt in {$path}");
            $this->assertTrue(str_contains($content, 'change_request_details'), "change_request_details fehlt in {$path}");
        }
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function buildChangeDto(array $overrides = []): CreateChangeRequestDto
    {
        return new CreateChangeRequestDto(
            requesterId:              $overrides['requesterId'] ?? 1,
            requesterRoleSlug:        $overrides['requesterRoleSlug'] ?? 'agent',
            title:                    $overrides['title'] ?? 'Geplantes Release Core-Service v2.4',
            description:              $overrides['description'] ?? 'Ausrollen der neuen Version inklusive Datenbank-Migration.',
            category:                 $overrides['category'] ?? 'Infrastruktur & Betrieb',
            changeCategory:           $overrides['changeCategory'] ?? ChangeCategory::RELEASE,
            targetType:               $overrides['targetType'] ?? ChangeTargetType::CMDB_ASSETS,
            affectedCiIds:            $overrides['affectedCiIds'] ?? [101],
            deploymentTypeId:         array_key_exists('deploymentTypeId', $overrides) ? $overrides['deploymentTypeId'] : null,
            riskLevel:                $overrides['riskLevel'] ?? ChangeRiskLevel::MEDIUM,
            impact:                   $overrides['impact'] ?? Impact::MEDIUM,
            urgency:                  $overrides['urgency'] ?? Urgency::MEDIUM,
            plannedStartAt:           $overrides['plannedStartAt'] ?? new DateTimeImmutable('2026-10-27 20:00:00'),
            plannedEndAt:             $overrides['plannedEndAt'] ?? new DateTimeImmutable('2026-10-27 22:00:00'),
            requiresDowntime:         $overrides['requiresDowntime'] ?? false,
            estimatedDowntimeMinutes: $overrides['estimatedDowntimeMinutes'] ?? 0,
            implementationPlan:       $overrides['implementationPlan'] ?? '1. Backup erstellen 2. Paket ausrollen 3. Dienst neustarten',
            rollbackPlan:             $overrides['rollbackPlan'] ?? 'Snapshot wiederherstellen und Vorversion starten.',
            testPlan:                 $overrides['testPlan'] ?? 'Health-Check-Endpunkt prüfen.',
            communicationPlan:        $overrides['communicationPlan'] ?? 'Wartungshinweis im Portal.',
            isEmergencyFastTrack:     $overrides['isEmergencyFastTrack'] ?? false,
            emergencyJustification:   $overrides['emergencyJustification'] ?? null,
            publishMaintenanceWindow: $overrides['publishMaintenanceWindow'] ?? false,
            monitoredServiceId:       $overrides['monitoredServiceId'] ?? null,
            relatedProblemTicketId:   $overrides['relatedProblemTicketId'] ?? null,
            relatedKnownErrorId:      $overrides['relatedKnownErrorId'] ?? null,
            catalogItemId:            $overrides['catalogItemId'] ?? null,
            customFields:             $overrides['customFields'] ?? null,
        );
    }

    /**
     * @return array{
     *     pdo: MockChangePdo,
     *     service: ChangeManagementService,
     *     templateService: TemplateManagementService,
     *     ticketRepo: TicketRepository,
     *     cmdbRepo: CmdbRepository,
     *     workflowRepo: WorkflowRepository,
     *     auditLogs: list<RecordAuditLogDto>
     * }
     */
    private function createTestEnvironment(): array
    {
        $pdo = new MockChangePdo();
        $auditLogs = [];

        $auditRepo = new class($auditLogs) extends AuditLogRepository {
            /** @param list<RecordAuditLogDto> $logs */
            public function __construct(private array &$logs) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };

        $catalogItems = [];
        $catalogRepo  = $this->createMockCatalogRepo($catalogItems);

        $tickets    = [];
        $ticketRepo = $this->createMockTicketRepo($tickets, $catalogItems);

        $cmdbAssets = [
            101 => new ConfigurationItem(
                id: 101, ciNumber: 'SRV-DB-01', name: 'Primary Database Server',
                type: CiType::SERVER, status: CiStatus::OPERATIONAL,
                ownerId: 5, ownerName: 'DB Owner', location: 'RZ-1', ipAddress: '10.0.1.10',
                attributes: ['os' => 'Linux'],
                createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                updatedAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                assetTag: 'SRV-DB-01',
            ),
            102 => new ConfigurationItem(
                id: 102, ciNumber: 'FW-CORE-01', name: 'Core Firewall Cluster',
                type: CiType::NETWORK, status: CiStatus::OPERATIONAL,
                ownerId: 6, ownerName: 'Net Owner', location: 'RZ-1', ipAddress: '10.0.0.1',
                attributes: ['os' => 'PAN-OS'],
                createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                updatedAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                assetTag: 'FW-CORE-01',
            ),
        ];
        $ticketAssetLinks = [];
        $approvals        = [];
        $cmdbRepo         = $this->createMockCmdbRepo($cmdbAssets, $ticketAssetLinks, $approvals);

        $workflowSteps = [];
        $workflowRepo  = $this->createMockWorkflowRepo($workflowSteps);

        $deploymentTypes = [
            1 => new ChangeDeploymentType(
                id: 1, slug: 'intune', name: 'Softwareverteilung (Intune)',
                description: null, icon: 'package', defaultRiskLevel: ChangeRiskLevel::MEDIUM,
                requiresCabByDefault: false, sortOrder: 10, isActive: true,
                createdAt: new DateTimeImmutable('2026-10-25 10:00:00'),
                updatedAt: new DateTimeImmutable('2026-10-25 10:00:00'),
            ),
        ];
        $changeDetails = [];
        $changeRepo    = $this->createMockChangeRepo($deploymentTypes, $changeDetails, $tickets, $ticketAssetLinks, $cmdbAssets);

        $broadcasts     = [];
        $statusPageRepo = $this->createMockStatusPageRepo($broadcasts);

        $slaRepo = new class extends SlaRepository {
            public function __construct() {}
        };

        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $dispatcher  = new EventDispatcher();
        $approvalService = new ApprovalWorkflowService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            ticketRepository:   $ticketRepo,
            auditLogger:        $auditLogger,
            clock:              $this->clock,
            eventDispatcher:    $dispatcher,
            workflowRepository: $workflowRepo,
            slaRepository:      $slaRepo,
        );

        $templateService = new TemplateManagementService(
            pdo:                $pdo,
            repository:         $catalogRepo,
            auditLogRepository: $auditRepo,
            clock:              $this->clock,
        );

        $service = new ChangeManagementService(
            pdo:                     $pdo,
            changeRepository:        $changeRepo,
            ticketRepository:        $ticketRepo,
            cmdbRepository:          $cmdbRepo,
            auditLogRepository:      $auditRepo,
            priorityMatrix:          (new \ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor(),
            catalogValidator:        new ServiceCatalogValidator(),
            approvalWorkflowService: $approvalService,
            clock:                   $this->clock,
            eventDispatcher:         $dispatcher,
            attachmentService:       null,
            statusPageRepository:    $statusPageRepo,
        );

        return [
            'pdo'             => $pdo,
            'service'         => $service,
            'templateService' => $templateService,
            'ticketRepo'      => $ticketRepo,
            'cmdbRepo'        => $cmdbRepo,
            'workflowRepo'    => $workflowRepo,
            'auditLogs'       => &$auditLogs,
        ];
    }

    /**
     * @param array<int, ServiceCatalogItem> $catalogItems
     */
    private function createMockCatalogRepo(array &$catalogItems): ServiceCatalogRepository
    {
        return new class($catalogItems) extends ServiceCatalogRepository {
            /** @param array<int, ServiceCatalogItem> $items */
            public function __construct(public array &$items) {}
            public function findById(int $id): ?ServiceCatalogItem { return $this->items[$id] ?? null; }
            public function findBySlug(string $slug): ?ServiceCatalogItem
            {
                foreach ($this->items as $it) {
                    if ($it->slug === $slug) return $it;
                }
                return null;
            }
            public function insert(ServiceCatalogItem $item): int
            {
                $id = count($this->items) + 1;
                $this->items[$id] = new ServiceCatalogItem(
                    id: $id, slug: $item->slug, name: $item->name, category: $item->category,
                    description: $item->description, formSchema: $item->formSchema,
                    defaultImpact: $item->defaultImpact, defaultUrgency: $item->defaultUrgency,
                    defaultPriority: $item->defaultPriority, requiresApproval: $item->requiresApproval,
                    isActive: $item->isActive, createdAt: $item->createdAt, updatedAt: $item->updatedAt,
                    templateType: $item->templateType, defaultTitlePrefix: $item->defaultTitlePrefix,
                    defaultDescriptionTemplate: $item->defaultDescriptionTemplate, isPublic: $item->isPublic,
                    sortOrder: $item->sortOrder, defaultServiceCenterId: $item->defaultServiceCenterId,
                    keywords: $item->keywords, isCsatEnabled: $item->isCsatEnabled,
                    workflowDefinition: $item->workflowDefinition,
                    defaultChangeCategory: $item->defaultChangeCategory,
                    defaultTargetType: $item->defaultTargetType,
                    defaultDeploymentTypeId: $item->defaultDeploymentTypeId,
                    defaultRiskLevel: $item->defaultRiskLevel,
                    defaultRollbackTemplate: $item->defaultRollbackTemplate,
                    defaultTestPlanTemplate: $item->defaultTestPlanTemplate,
                );
                return $id;
            }
        };
    }

    /**
     * @param array<int, Ticket> $tickets
     * @param array<int, ServiceCatalogItem> $catalogItems
     */
    private function createMockTicketRepo(array &$tickets, array &$catalogItems): TicketRepository
    {
        return new class($tickets, $catalogItems) extends TicketRepository {
            /**
             * @param array<int, Ticket> $tickets
             * @param array<int, ServiceCatalogItem> $catalogItems
             */
            public function __construct(public array &$tickets, public array &$catalogItems) {}

            public function findCatalogItemById(int $id): ?ServiceCatalogItem
            {
                return $this->catalogItems[$id] ?? null;
            }

            public function insertTicket(
                string $ticketNumber,
                TicketType $type,
                ?int $catalogItemId,
                int $requesterId,
                ?int $assignedAgentId,
                string $title,
                string $description,
                string $category,
                TicketStatus $status,
                Impact $impact,
                Urgency $urgency,
                Priority $priority,
                ?array $customFields,
                DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1,
                ?string $externalAlarmId = null,
            ): int {
                $id = count($this->tickets) + 1;
                $this->tickets[$id] = new Ticket(
                    id: $id, ticketNumber: $ticketNumber, type: $type,
                    catalogItemId: $catalogItemId, catalogItemName: $catalogItemId ? ($this->catalogItems[$catalogItemId]->name ?? null) : null,
                    requesterId: $requesterId, requesterName: 'Test Agent', requesterDepartment: 'IT',
                    assignedAgentId: $assignedAgentId, assignedAgentName: null, masterTicketId: null,
                    title: $title, description: $description, category: $category, status: $status,
                    impact: $impact, urgency: $urgency, priority: $priority, customFields: $customFields,
                    resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, serviceCenterId: $serviceCenterId,
                );
                return $id;
            }

            public function updateTicketNumber(int $ticketId, string $ticketNumber): void
            {
                $t = $this->tickets[$ticketId] ?? null;
                if ($t !== null) {
                    $this->tickets[$ticketId] = new Ticket(
                        id: $t->id, ticketNumber: $ticketNumber, type: $t->type,
                        catalogItemId: $t->catalogItemId, catalogItemName: $t->catalogItemName,
                        requesterId: $t->requesterId, requesterName: $t->requesterName, requesterDepartment: $t->requesterDepartment,
                        assignedAgentId: $t->assignedAgentId, assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                        title: $t->title, description: $t->description, category: $t->category, status: $t->status,
                        impact: $t->impact, urgency: $t->urgency, priority: $t->priority, customFields: $t->customFields,
                        resolutionSummary: $t->resolutionSummary, version: $t->version, resolvedAt: $t->resolvedAt,
                        closedAt: $t->closedAt, createdAt: $t->createdAt, updatedAt: $t->updatedAt,
                        serviceCenterId: $t->serviceCenterId,
                    );
                }
            }

            public function findById(int $id): ?Ticket
            {
                return $this->tickets[$id] ?? null;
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
                $t = $this->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) {
                    return false;
                }
                $this->tickets[$ticketId] = new Ticket(
                    id: $t->id, ticketNumber: $t->ticketNumber, type: $t->type,
                    catalogItemId: $t->catalogItemId, catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId, requesterName: $t->requesterName, requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: $t->assignedAgentId, assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                    title: $t->title, description: $t->description, category: $t->category, status: $newStatus,
                    impact: $t->impact, urgency: $t->urgency, priority: $t->priority, customFields: $t->customFields,
                    resolutionSummary: $resolutionSummary, version: $t->version + 1, resolvedAt: $resolvedAtUtc,
                    closedAt: $closedAtUtc, createdAt: $t->createdAt, updatedAt: $nowUtc,
                    serviceCenterId: $t->serviceCenterId,
                );
                return true;
            }
        };
    }

    /**
     * @param array<int, ConfigurationItem> $cmdbAssets
     * @param array<int, list<int>> $ticketAssetLinks
     * @param array<int, TicketApproval> $approvals
     */
    private function createMockCmdbRepo(array &$cmdbAssets, array &$ticketAssetLinks, array &$approvals): CmdbRepository
    {
        return new class($cmdbAssets, $ticketAssetLinks, $approvals) extends CmdbRepository {
            /**
             * @param array<int, ConfigurationItem> $assets
             * @param array<int, list<int>> $links
             * @param array<int, TicketApproval> $approvals
             */
            public function __construct(
                public array &$assets,
                public array &$links,
                public array &$approvals,
            ) {}

            public function findById(int $id): ?ConfigurationItem
            {
                return $this->assets[$id] ?? null;
            }

            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int
            {
                $this->links[$ticketId] ??= [];
                if (!in_array($ciId, $this->links[$ticketId], true)) {
                    $this->links[$ticketId][] = $ciId;
                }
                return count($this->links[$ticketId]);
            }

            public function findAssetsByTicketId(int $ticketId): array
            {
                $ids = $this->links[$ticketId] ?? [];
                $res = [];
                $linkId = 1;
                foreach ($ids as $id) {
                    if (isset($this->assets[$id])) {
                        $ci = $this->assets[$id];
                        $res[] = new TicketAssetLink(
                            id: $linkId++,
                            ticketId: $ticketId,
                            ciId: $ci->id,
                            ciNumber: $ci->ciNumber,
                            ciName: $ci->name,
                            ciType: $ci->type->value,
                            ciStatus: $ci->status->value,
                            impactType: 'change_target',
                            createdAt: new DateTimeImmutable('2026-10-25 10:00:00'),
                        );
                    }
                }
                return $res;
            }

            public function updateStatus(int $ciId, CiStatus $status): void
            {
                $ci = $this->assets[$ciId] ?? null;
                if ($ci !== null) {
                    $this->assets[$ciId] = new ConfigurationItem(
                        id: $ci->id, ciNumber: $ci->ciNumber, name: $ci->name, type: $ci->type,
                        status: $status, ownerId: $ci->ownerId, ownerName: $ci->ownerName,
                        location: $ci->location, ipAddress: $ci->ipAddress, attributes: $ci->attributes,
                        createdAt: $ci->createdAt, updatedAt: new DateTimeImmutable('now'),
                        assetTag: $ci->assetTag,
                    );
                }
            }

            public function insertApproval(
                int $ticketId,
                int $stepNumber,
                ?int $approverId,
                string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING,
                string $approverSource = 'role',
                ?int $deputyUserId = null,
                ?int $positionId = null,
                ?int $customGroupId = null,
                ?string $ldapGroupName = null,
            ): int {
                $id = count($this->approvals) + 1;
                $this->approvals[$id] = new TicketApproval(
                    id: $id, ticketId: $ticketId, stepNumber: $stepNumber,
                    approverId: $approverId, approverName: null, roleSlug: $roleSlug,
                    status: $status, comment: null, decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-25 10:00:00'),
                    approverSource: $approverSource,
                    deputyUserId: $deputyUserId,
                    positionId: $positionId,
                    customGroupId: $customGroupId,
                    ldapGroupName: $ldapGroupName,
                );
                return $id;
            }

            public function findApprovalById(int $id): ?TicketApproval
            {
                return $this->approvals[$id] ?? null;
            }

            public function findApprovalsByTicketId(int $ticketId): array
            {
                return array_values(array_filter(
                    $this->approvals,
                    static fn(TicketApproval $a): bool => $a->ticketId === $ticketId
                ));
            }
        };
    }

    /**
     * @param array<int, \App\Models\TicketWorkflowStep> $workflowSteps
     */
    private function createMockWorkflowRepo(array &$workflowSteps): WorkflowRepository
    {
        return new class($workflowSteps) extends WorkflowRepository {
            /** @param array<int, \App\Models\TicketWorkflowStep> $steps */
            public function __construct(public array &$steps) {}

            public function insertStep(
                int $ticketId,
                string $stepKey,
                string $name,
                WorkflowStepType $stepType,
                WorkflowStepStatus $status,
                array $dependsOn,
                bool $isVisibleToRequester,
                array $config = [],
                ?string $linkedEntityType = null,
                ?int $linkedEntityId = null,
            ): int {
                $id = count($this->steps) + 1;
                $this->steps[$id] = new \App\Models\TicketWorkflowStep(
                    id: $id, ticketId: $ticketId, stepKey: $stepKey, name: $name,
                    stepType: $stepType, status: $status, dependsOn: $dependsOn,
                    isVisibleToRequester: $isVisibleToRequester, config: $config,
                    linkedEntityType: $linkedEntityType, linkedEntityId: $linkedEntityId,
                    errorMessage: null, completedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-25 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-25 10:00:00'),
                );
                return $id;
            }

            public function findStepsByTicketId(int $ticketId): array
            {
                return array_values(array_filter(
                    $this->steps,
                    static fn(\App\Models\TicketWorkflowStep $s): bool => $s->ticketId === $ticketId
                ));
            }

            public function updateStepLinkedEntity(int $stepId, string $entityType, int $entityId): void
            {
                $s = $this->steps[$stepId] ?? null;
                if ($s !== null) {
                    $this->steps[$stepId] = new \App\Models\TicketWorkflowStep(
                        id: $s->id, ticketId: $s->ticketId, stepKey: $s->stepKey, name: $s->name,
                        stepType: $s->stepType, status: $s->status, dependsOn: $s->dependsOn,
                        isVisibleToRequester: $s->isVisibleToRequester, config: $s->config,
                        linkedEntityType: $entityType, linkedEntityId: $entityId,
                        errorMessage: $s->errorMessage, completedAt: $s->completedAt,
                        createdAt: $s->createdAt, updatedAt: $s->updatedAt,
                    );
                }
            }

            public function updateStepStatus(
                int $stepId,
                WorkflowStepStatus $status,
                ?DateTimeImmutable $completedAtUtc = null,
                ?string $errorMessage = null,
            ): void {
                $s = $this->steps[$stepId] ?? null;
                if ($s !== null) {
                    $this->steps[$stepId] = new \App\Models\TicketWorkflowStep(
                        id: $s->id, ticketId: $s->ticketId, stepKey: $s->stepKey, name: $s->name,
                        stepType: $s->stepType, status: $status, dependsOn: $s->dependsOn,
                        isVisibleToRequester: $s->isVisibleToRequester, config: $s->config,
                        linkedEntityType: $s->linkedEntityType, linkedEntityId: $s->linkedEntityId,
                        errorMessage: $errorMessage, completedAt: $completedAtUtc,
                        createdAt: $s->createdAt, updatedAt: $s->updatedAt,
                    );
                }
            }
        };
    }

    /**
     * @param array<int, ChangeDeploymentType> $deploymentTypes
     * @param array<int, ChangeRequestDetail> $changeDetails
     * @param array<int, Ticket> $tickets
     * @param array<int, list<int>> $ticketAssetLinks
     * @param array<int, ConfigurationItem> $cmdbAssets
     */
    private function createMockChangeRepo(
        array &$deploymentTypes,
        array &$changeDetails,
        array &$tickets,
        array &$ticketAssetLinks,
        array &$cmdbAssets,
    ): ChangeManagementRepository {
        return new class($deploymentTypes, $changeDetails, $tickets, $ticketAssetLinks, $cmdbAssets) extends ChangeManagementRepository {
            /**
             * @param array<int, ChangeDeploymentType> $deploymentTypes
             * @param array<int, ChangeRequestDetail> $details
             * @param array<int, Ticket> $tickets
             * @param array<int, list<int>> $links
             * @param array<int, ConfigurationItem> $assets
             */
            public function __construct(
                public array &$deploymentTypes,
                public array &$details,
                public array &$tickets,
                public array &$links,
                public array &$assets,
            ) {}

            public function findAllDeploymentTypes(bool $onlyActive = true): array
            {
                return array_values(array_filter(
                    $this->deploymentTypes,
                    static fn(ChangeDeploymentType $d): bool => !$onlyActive || $d->isActive
                ));
            }

            public function findDeploymentTypeById(int $id): ?ChangeDeploymentType
            {
                return $this->deploymentTypes[$id] ?? null;
            }

            public function findDeploymentTypeBySlug(string $slug): ?ChangeDeploymentType
            {
                foreach ($this->deploymentTypes as $dt) {
                    if ($dt->slug === $slug) return $dt;
                }
                return null;
            }

            public function insertDeploymentType(ChangeDeploymentType $type): int
            {
                $id = count($this->deploymentTypes) + 1;
                $this->deploymentTypes[$id] = new ChangeDeploymentType(
                    id: $id, slug: $type->slug, name: $type->name, description: $type->description,
                    icon: $type->icon, defaultRiskLevel: $type->defaultRiskLevel,
                    requiresCabByDefault: $type->requiresCabByDefault, sortOrder: $type->sortOrder,
                    isActive: $type->isActive, createdAt: $type->createdAt, updatedAt: $type->updatedAt,
                );
                return $id;
            }

            public function updateDeploymentType(ChangeDeploymentType $type): void
            {
                $this->deploymentTypes[$type->id] = $type;
            }

            public function toggleDeploymentType(int $id, bool $isActive, DateTimeImmutable $nowUtc): void
            {
                $dt = $this->deploymentTypes[$id] ?? null;
                if ($dt !== null) {
                    $this->deploymentTypes[$id] = new ChangeDeploymentType(
                        id: $dt->id, slug: $dt->slug, name: $dt->name, description: $dt->description,
                        icon: $dt->icon, defaultRiskLevel: $dt->defaultRiskLevel,
                        requiresCabByDefault: $dt->requiresCabByDefault, sortOrder: $dt->sortOrder,
                        isActive: $isActive, createdAt: $dt->createdAt, updatedAt: $nowUtc,
                    );
                }
            }

            public function insertChangeDetails(ChangeRequestDetail $detail): void
            {
                $this->details[$detail->ticketId] = $detail;
            }

            public function findChangeDetailByTicketId(int $ticketId): ?ChangeRequestDetail
            {
                return $this->details[$ticketId] ?? null;
            }

            public function updateChangePhaseAndOutcome(
                int $ticketId,
                ChangePhase $phase,
                ?DateTimeImmutable $actualStartAtUtc,
                ?DateTimeImmutable $actualEndAtUtc,
                ?ChangeOutcome $outcome,
                ?string $pirSummary,
                ?int $pirCompletedByUserId,
                ?DateTimeImmutable $pirCompletedAtUtc,
                DateTimeImmutable $nowUtc,
            ): void {
                $d = $this->details[$ticketId] ?? null;
                if ($d !== null) {
                    $this->details[$ticketId] = new ChangeRequestDetail(
                        ticketId: $d->ticketId, changeCategory: $d->changeCategory,
                        targetType: $d->targetType, deploymentTypeId: $d->deploymentTypeId,
                        deploymentTypeName: $d->deploymentTypeName, deploymentTypeIcon: $d->deploymentTypeIcon,
                        riskLevel: $d->riskLevel, changePhase: $phase,
                        isEmergencyFastTrack: $d->isEmergencyFastTrack,
                        emergencyJustification: $d->emergencyJustification,
                        plannedStartAt: $d->plannedStartAt, plannedEndAt: $d->plannedEndAt,
                        actualStartAt: $actualStartAtUtc, actualEndAt: $actualEndAtUtc,
                        requiresDowntime: $d->requiresDowntime,
                        estimatedDowntimeMinutes: $d->estimatedDowntimeMinutes,
                        implementationPlan: $d->implementationPlan, rollbackPlan: $d->rollbackPlan,
                        testPlan: $d->testPlan, communicationPlan: $d->communicationPlan,
                        publishMaintenanceWindow: $d->publishMaintenanceWindow,
                        monitoredServiceId: $d->monitoredServiceId, monitoredServiceName: $d->monitoredServiceName,
                        broadcastId: $d->broadcastId, relatedProblemTicketId: $d->relatedProblemTicketId,
                        relatedProblemTicketNumber: $d->relatedProblemTicketNumber,
                        relatedKnownErrorId: $d->relatedKnownErrorId,
                        relatedKnownErrorTitle: $d->relatedKnownErrorTitle,
                        pirSummary: $pirSummary, outcome: $outcome,
                        pirCompletedByUserId: $pirCompletedByUserId, pirCompletedByUserName: 'Test Agent',
                        pirCompletedAt: $pirCompletedAtUtc, createdAt: $d->createdAt, updatedAt: $nowUtc,
                    );
                }
            }

            public function updateBroadcastId(int $ticketId, int $broadcastId, DateTimeImmutable $nowUtc): void
            {
                $d = $this->details[$ticketId] ?? null;
                if ($d !== null) {
                    $this->details[$ticketId] = new ChangeRequestDetail(
                        ticketId: $d->ticketId, changeCategory: $d->changeCategory,
                        targetType: $d->targetType, deploymentTypeId: $d->deploymentTypeId,
                        deploymentTypeName: $d->deploymentTypeName, deploymentTypeIcon: $d->deploymentTypeIcon,
                        riskLevel: $d->riskLevel, changePhase: $d->changePhase,
                        isEmergencyFastTrack: $d->isEmergencyFastTrack,
                        emergencyJustification: $d->emergencyJustification,
                        plannedStartAt: $d->plannedStartAt, plannedEndAt: $d->plannedEndAt,
                        actualStartAt: $d->actualStartAt, actualEndAt: $d->actualEndAt,
                        requiresDowntime: $d->requiresDowntime,
                        estimatedDowntimeMinutes: $d->estimatedDowntimeMinutes,
                        implementationPlan: $d->implementationPlan, rollbackPlan: $d->rollbackPlan,
                        testPlan: $d->testPlan, communicationPlan: $d->communicationPlan,
                        publishMaintenanceWindow: $d->publishMaintenanceWindow,
                        monitoredServiceId: $d->monitoredServiceId, monitoredServiceName: $d->monitoredServiceName,
                        broadcastId: $broadcastId, relatedProblemTicketId: $d->relatedProblemTicketId,
                        relatedProblemTicketNumber: $d->relatedProblemTicketNumber,
                        relatedKnownErrorId: $d->relatedKnownErrorId,
                        relatedKnownErrorTitle: $d->relatedKnownErrorTitle,
                        pirSummary: $d->pirSummary, outcome: $d->outcome,
                        pirCompletedByUserId: $d->pirCompletedByUserId,
                        pirCompletedByUserName: $d->pirCompletedByUserName,
                        pirCompletedAt: $d->pirCompletedAt, createdAt: $d->createdAt, updatedAt: $nowUtc,
                    );
                }
            }

            public function findConflictingChanges(
                DateTimeImmutable $startUtc,
                DateTimeImmutable $endUtc,
                array $ciIds,
                ?int $deploymentTypeId,
                ?int $excludeTicketId = null
            ): array {
                $conflicts = [];
                foreach ($this->details as $tid => $d) {
                    if ($excludeTicketId !== null && $tid === $excludeTicketId) continue;
                    if (!$d->changePhase->isActiveForConflict()) continue;
                    if (!($d->plannedStartAt < $endUtc && $d->plannedEndAt > $startUtc)) continue;

                    $matched = false;
                    if ($deploymentTypeId !== null && $d->targetsDeploymentType() && $d->deploymentTypeId === $deploymentTypeId) {
                        $matched = true;
                    }
                    if ($ciIds !== [] && $d->targetsCmdbAssets()) {
                        $linked = $this->links[$tid] ?? [];
                        if (array_intersect($ciIds, $linked) !== []) {
                            $matched = true;
                        }
                    }
                    if ($matched && isset($this->tickets[$tid])) {
                        $conflicts[] = [
                            'ticket'          => $this->tickets[$tid],
                            'detail'          => $d,
                            'conflict_reason' => 'Zeit- und Ressourcenkonflikt',
                        ];
                    }
                }
                return $conflicts;
            }

            public function findChangesForCalendar(
                DateTimeImmutable $fromUtc,
                DateTimeImmutable $toUtc,
                ?ChangeCategory $category = null,
                ?ChangePhase $phase = null
            ): array {
                $res = [];
                foreach ($this->details as $tid => $d) {
                    if (!($d->plannedStartAt < $toUtc && $d->plannedEndAt > $fromUtc)) continue;
                    if ($category !== null && $d->changeCategory !== $category) continue;
                    if ($phase !== null && $d->changePhase !== $phase) continue;
                    $ids = $this->links[$tid] ?? [];
                    $names = [];
                    foreach ($ids as $cid) {
                        if (isset($this->assets[$cid])) {
                            $names[] = $this->assets[$cid]->name;
                        }
                    }
                    $res[] = [
                        'ticket'      => $this->tickets[$tid],
                        'detail'      => $d,
                        'asset_names' => $names,
                        'asset_ids'   => $ids,
                    ];
                }
                return $res;
            }
        };
    }

    /**
     * @param array<int, ServiceIncidentBroadcast> $broadcasts
     */
    private function createMockStatusPageRepo(array &$broadcasts): StatusPageRepository
    {
        return new class($broadcasts) extends StatusPageRepository {
            /** @param array<int, ServiceIncidentBroadcast> $broadcasts */
            public function __construct(public array &$broadcasts) {}

            public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int
            {
                $id = count($this->broadcasts) + 1;
                $this->broadcasts[$id] = new ServiceIncidentBroadcast(
                    id: $id, serviceId: $dto->serviceId,
                    title: $dto->title, message: $dto->message, severity: $dto->severity,
                    status: $dto->status, startTime: $dto->startTime, endTime: $dto->endTime,
                    pauseSla: $dto->pauseSla, showBannerInPortal: $dto->showBannerInPortal,
                    createdByUserId: $dto->userId,
                    createdAt: $now, updatedAt: $now,
                    serviceName: 'Test Service', createdByName: 'Test Agent',
                );
                return $id;
            }

            public function linkTicket(int $broadcastId, int $ticketId, DateTimeImmutable $now): void {}

            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast
            {
                return $this->broadcasts[$id] ?? null;
            }

            public function updateBroadcastStatus(
                int $id,
                BroadcastStatus $status,
                ?DateTimeImmutable $endTime,
                DateTimeImmutable $now
            ): void {
                $b = $this->broadcasts[$id] ?? null;
                if ($b !== null) {
                    $this->broadcasts[$id] = new ServiceIncidentBroadcast(
                        id: $b->id, serviceId: $b->serviceId,
                        title: $b->title, message: $b->message, severity: $b->severity,
                        status: $status, startTime: $b->startTime, endTime: $endTime ?? $b->endTime,
                        pauseSla: $b->pauseSla,
                        showBannerInPortal: $b->showBannerInPortal, createdByUserId: $b->createdByUserId,
                        createdAt: $b->createdAt, updatedAt: $now,
                        serviceName: $b->serviceName, createdByName: $b->createdByName,
                    );
                }
            }
        };
    }

    private function assertTrue(bool $condition, string $message = 'Expected true'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message = 'Expected false'): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: Expected {$expStr}, got {$actStr}. {$message}");
        }
    }

    private function assertNotNull(mixed $value, string $message = 'Expected non-null value'): void
    {
        $this->assertions++;
        if ($value === null) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertNull(mixed $value, string $message = 'Expected null value'): void
    {
        $this->assertions++;
        if ($value !== null) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new EnterpriseChangeManagementTest())->runAll();
}
