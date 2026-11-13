<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\UpdateProcurementRequestDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\ValidationException;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use App\Services\ProcurementDocumentExtractorService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once __DIR__ . '/AppProcurementServiceTest.php';

/**
 * Unit-Tests für F-056: Flexibler Blueprint-Workflow, Triage-Konfiguration & Erweiterte Bedingungs-Engine.
 */
final class FlexibleBlueprintWorkflowAndTriageTest
{
    private MockProcurementPdo $pdo;
    private InMemoryBlueprintRepo $blueprintRepo;
    private InMemoryProcurementRepo $procurementRepo;
    private InMemoryGateRepo $gateRepo;
    private InMemoryProcurementAuditRepo $auditRepo;
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementService $procurementService;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testCustomizableTriageAndFastTrackWithoutTriage();

        $this->setUp();
        $this->testPermanentGovernanceFieldsAndDynamicAssignees();

        $this->setUp();
        $this->testCompoundConditionsAndDeferredGateOutputEvaluation();

        $this->setUp();
        $this->testAutomaticGateApprovalFastTrack();

        $this->setUp();
        $this->testRequiredDocumentCategoriesEnforcement();

        $this->setUp();
        $this->testConfigurableGoLiveTransitionMandatoryArtifacts();

        echo "[OK] FlexibleBlueprintWorkflowAndTriageTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->pdo             = new MockProcurementPdo();
        $this->blueprintRepo   = new InMemoryBlueprintRepo();
        $this->procurementRepo = new InMemoryProcurementRepo();
        $this->gateRepo        = new InMemoryGateRepo();
        $this->auditRepo       = new InMemoryProcurementAuditRepo();

        $this->blueprintService = new AppProcurementBlueprintService(
            $this->pdo,
            $this->blueprintRepo,
            $this->auditRepo
        );

        $this->procurementService = new AppProcurementService(
            $this->pdo,
            $this->procurementRepo,
            $this->gateRepo,
            $this->blueprintRepo,
            $this->auditRepo,
            new ProcurementDocumentExtractorService(),
            new AppProcurementPdfService(),
            null,
            sys_get_temp_dir() . '/serviceanker_f056_test_' . getmypid()
        );
    }

    private function testCustomizableTriageAndFastTrackWithoutTriage(): void
    {
        // 1. Legacy-Blueprint ohne stage_0_triage und ohne Flag -> normalizeStagesWithTriage ergänzt Phase 0 automatisch
        $legacyStages = [
            [
                'stage_key' => 'stage_1_review',
                'title'     => 'Phase 1: Fachprüfung',
                'gates'     => [
                    [
                        'gate_key'             => 'gate_sec',
                        'title'                => 'ISB-Prüfung',
                        'assignee_type'        => 'role',
                        'assignee_value'       => 'revisor',
                        'depends_on_gate_keys' => [],
                    ],
                ],
            ],
        ];
        $normalized = AppProcurementBlueprintService::normalizeStagesWithTriage($legacyStages, []);
        $this->assertSame(2, count($normalized), 'Legacy-Blueprint muss automatisch um stage_0_triage ergänzt werden.');
        $this->assertSame('stage_0_triage', $normalized[0]['stage_key'], 'Erste Phase muss stage_0_triage sein.');
        $this->assertSame(
            ['gate_acceptance_business_owner', 'gate_acceptance_functional_admin', 'gate_acceptance_technical_owner'],
            $normalized[1]['gates'][0]['depends_on_gate_keys'],
            'Einstiegs-Gates der Folgephase müssen auf die 3 Rollen-Übernahme-Gates verweisen.'
        );

        // 2. Fast-Track-Blueprint mit custom_stages_include_triage: true und bewusst entfernter Triage-Phase
        $fastTrackBp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Fast-Track ohne Triage',
            slug: 'fast-track-no-triage',
            description: 'Direkte Fachprüfung ohne Phase 0',
            icon: 'zap',
            intakeFormSchema: [],
            stagesDefinition: $legacyStages,
            pdfConfig: ['custom_stages_include_triage' => true],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $fastTrackBp->id,
            title: 'Fast-Track Beschaffung',
            applicationName: 'QuickTool',
            vendorName: 'Quick Inc.',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            businessOwnerUserId: null,
            technicalOwnerUserId: null,
            serviceCenterId: 1,
            costCenter: '1000',
            estimatedUsersCount: 5,
            estimatedOneTimeCost: 0.0,
            estimatedAnnualCost: 100.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '20',
            functionalAdminType: 'user',
            functionalAdminValue: '21',
            technicalOwnerType: 'user',
            technicalOwnerValue: '22'
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(1, count($gates), 'Fast-Track-Blueprint ohne Triage darf nur das konfigurierte Fach-Gate erzeugen.');
        $this->assertSame('gate_sec', $gates[0]->gateKey);
        $this->assertSame(ProcurementGateStatus::PENDING, $gates[0]->status, 'Start-Gate muss sofort PENDING sein.');
    }

    private function testPermanentGovernanceFieldsAndDynamicAssignees(): void
    {
        // Selbst wenn nur 1 Feld übergeben wird, stellt ensurePermanentGovernanceFields alle 4 Pflichtfelder her
        $ensured = AppProcurementBlueprintService::ensurePermanentGovernanceFields([
            ['key' => 'cost_center', 'label' => 'Kostenstelle', 'type' => 'text', 'required' => false, 'is_active' => true],
        ]);
        $keys = array_map(static fn(array $f): string => (string) $f['key'], $ensured);
        $this->assertTrue(in_array('service_center_id', $keys, true), 'service_center_id muss enthalten sein.');
        $this->assertTrue(in_array('business_owner', $keys, true), 'business_owner muss enthalten sein.');
        $this->assertTrue(in_array('functional_admin', $keys, true), 'functional_admin muss enthalten sein.');
        $this->assertTrue(in_array('technical_owner', $keys, true), 'technical_owner muss enthalten sein.');

        foreach ($ensured as $f) {
            if (in_array($f['key'], AppProcurementBlueprintService::PERMANENT_GOVERNANCE_KEYS, true)) {
                $this->assertTrue($f['required'] === true && $f['is_active'] === true, "Permanentes Feld {$f['key']} muss aktiv & Pflicht sein.");
            }
        }

        // Blueprint mit dynamischen Zuständigkeitstypen in Phase 2 speichern
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Dynamische Rollen-Gates',
            slug: 'dyn-role-gates',
            description: 'Testet business_owner, functional_admin, technical_owner als Gate-Assignee',
            icon: 'users',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1_ fachabnahme',
                    'title'     => 'Phase 1: Abnahme durch benannte Verantwortliche',
                    'gates'     => [
                        [
                            'gate_key'             => 'gate_bo_signoff',
                            'title'                => 'Fachfreigabe durch Anwendungsverantwortung',
                            'assignee_type'        => 'business_owner',
                            'assignee_value'       => 'selected',
                            'depends_on_gate_keys' => [],
                        ],
                        [
                            'gate_key'             => 'gate_fa_signoff',
                            'title'                => 'Konfigurationsprüfung durch Fachliche Administration',
                            'assignee_type'        => 'functional_admin',
                            'assignee_value'       => 'selected',
                            'depends_on_gate_keys' => ['gate_bo_signoff'],
                        ],
                        [
                            'gate_key'             => 'gate_to_signoff',
                            'title'                => 'Betriebsprüfung durch Technische Administration',
                            'assignee_type'        => 'technical_owner',
                            'assignee_value'       => 'selected',
                            'depends_on_gate_keys' => ['gate_bo_signoff'],
                        ],
                    ],
                ],
            ],
            pdfConfig: ['custom_stages_include_triage' => true],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Dynamische Zuweisung Test',
            applicationName: 'GovApp',
            vendorName: 'GovVendor',
            targetVersion: '2.0',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            requesterUserId: 10,
            businessOwnerUserId: 31,
            technicalOwnerUserId: null,
            serviceCenterId: 1,
            costCenter: '2000',
            estimatedUsersCount: 25,
            estimatedOneTimeCost: 500.0,
            estimatedAnnualCost: 1200.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: false,
            businessOwnerType: 'user',
            businessOwnerValue: '31',
            functionalAdminType: 'position',
            functionalAdminValue: '7',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'teamlead'
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame('user', $gates[0]->assigneeType);
        $this->assertSame('31', $gates[0]->assigneeValue);
        $this->assertSame('position', $gates[1]->assigneeType);
        $this->assertSame('7', $gates[1]->assigneeValue);
        $this->assertSame('role', $gates[2]->assigneeType);
        $this->assertSame('teamlead', $gates[2]->assigneeValue);

        // Draft aktualisieren mit geänderten Verantwortlichen -> Gates müssen synchronisiert werden
        $this->procurementService->updateDraft(new UpdateProcurementRequestDto(
            id: $req->id,
            title: 'Dynamische Zuweisung Test',
            applicationName: 'GovApp',
            vendorName: 'GovVendor',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            actorUserId: 10,
            targetVersion: '2.0',
            businessOwnerUserId: 45,
            technicalOwnerUserId: 46,
            serviceCenterId: 2,
            costCenter: '2000',
            estimatedUsersCount: 25,
            estimatedOneTimeCost: 500.0,
            estimatedAnnualCost: 1200.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '45',
            functionalAdminType: 'role',
            functionalAdminValue: 'agent',
            technicalOwnerType: 'user',
            technicalOwnerValue: '46'
        ));

        $updatedGates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame('user', $updatedGates[0]->assigneeType);
        $this->assertSame('45', $updatedGates[0]->assigneeValue);
        $this->assertSame('role', $updatedGates[1]->assigneeType);
        $this->assertSame('agent', $updatedGates[1]->assigneeValue);
        $this->assertSame('user', $updatedGates[2]->assigneeType);
        $this->assertSame('46', $updatedGates[2]->assigneeValue);
    }

    private function testCompoundConditionsAndDeferredGateOutputEvaluation(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Deferred Gate Condition Blueprint',
            slug: 'deferred-gate-cond',
            description: 'Testet UND/ODER-Regelgruppen und Gate-Output-Referenzen',
            icon: 'git-branch',
            intakeFormSchema: [
                ['key' => 'cloud_hosted', 'label' => 'Cloud?', 'type' => 'select', 'options' => [['value' => 'yes', 'label' => 'Ja'], ['value' => 'no', 'label' => 'Nein']]],
            ],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_0_triage',
                    'title'     => 'Phase 0: Triage',
                    'gates'     => [
                        [
                            'gate_key'             => 'gate_triage_sc',
                            'title'                => 'Triage durch Service-Center',
                            'assignee_type'        => 'service_center',
                            'assignee_value'       => 'selected',
                            'depends_on_gate_keys' => [],
                            'form_schema'          => [
                                [
                                    'key'     => 'risk_class',
                                    'label'   => 'Risikoklasse aus Triage',
                                    'type'    => 'select',
                                    'options' => [
                                        ['value' => 'low', 'label' => 'Niedrig'],
                                        ['value' => 'high', 'label' => 'Hoch'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'stage_key' => 'stage_1_security',
                    'title'     => 'Phase 1: Sicherheitsprüfung',
                    'gates'     => [
                        [
                            'gate_key'             => 'gate_deep_sec',
                            'title'                => 'Vertiefte Sicherheitsprüfung (bei Triage-Risiko=Hoch ODER Kosten>10000)',
                            'assignee_type'        => 'role',
                            'assignee_value'       => 'revisor',
                            'depends_on_gate_keys' => ['gate_triage_sc'],
                            'condition'            => [
                                'match' => 'any',
                                'rules' => [
                                    ['field' => 'gate.gate_triage_sc.risk_class', 'operator' => 'equals', 'value' => 'high'],
                                    ['field' => 'estimated_annual_cost', 'operator' => 'greater_than', 'value' => 10000],
                                ],
                            ],
                        ],
                        [
                            'gate_key'             => 'gate_final_board',
                            'title'                => 'Abschlussfreigabe',
                            'assignee_type'        => 'role',
                            'assignee_value'       => 'approver',
                            'depends_on_gate_keys' => ['gate_deep_sec'],
                        ],
                    ],
                ],
            ],
            pdfConfig: ['custom_stages_include_triage' => true],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        // Fall A: Jahreskosten = 2000 (<= 10000), Triage noch offen -> gate_deep_sec muss zunächst LOCKED bleiben (Deferred Evaluation!)
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Deferred Check Request',
            applicationName: 'RiskApp',
            vendorName: 'Vendor X',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            businessOwnerUserId: 20,
            technicalOwnerUserId: 22,
            serviceCenterId: 1,
            costCenter: '3000',
            estimatedUsersCount: 10,
            estimatedOneTimeCost: 0.0,
            estimatedAnnualCost: 2000.0,
            currency: 'EUR',
            intakeData: ['cloud_hosted' => 'yes'],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '20',
            functionalAdminType: 'user',
            functionalAdminValue: '21',
            technicalOwnerType: 'user',
            technicalOwnerValue: '22'
        ));

        $gatesBefore = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $gatesBefore[0]->status, 'Triage-Gate muss PENDING sein.');
        $this->assertSame(
            ProcurementGateStatus::LOCKED,
            $gatesBefore[1]->status,
            'gate_deep_sec referenziert noch unentschiedenes Triage-Gate und muss daher LOCKED bleiben (nicht vorab übersprungen!).'
        );

        // Jetzt entscheidet Triage mit risk_class = 'low' -> Bedingung (risk_class == high ODER cost > 10000) ist FALSE -> gate_deep_sec wird SKIPPED_BY_CONDITION und gate_final_board wird PENDING!
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req->id,
            gateInstanceId: $gatesBefore[0]->id,
            actorUserId: 5,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['risk_class' => 'low'],
            conditionsText: null,
            decisionComment: 'Geringes Risiko in Triage festgestellt',
            aiAssisted: false,
            aiSourceAttachmentIds: []
        ));

        $gatesAfterLow = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(
            ProcurementGateStatus::SKIPPED_BY_CONDITION,
            $gatesAfterLow[1]->status,
            'Nach Triage-Entscheidung mit risk_class=low muss gate_deep_sec automatisch übersprungen werden.'
        );
        $this->assertSame(
            ProcurementGateStatus::PENDING,
            $gatesAfterLow[2]->status,
            'Folge-Gate gate_final_board muss sofort auf PENDING vorrücken.'
        );
    }

    private function testAutomaticGateApprovalFastTrack(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Auto-Approval Fast-Track Blueprint',
            slug: 'auto-approve-bp',
            description: 'Testet auto_approve_condition für Kleinstbeschaffungen',
            icon: 'check-circle',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1_commercial',
                    'title'     => 'Phase 1: Kaufmännische Freigabe',
                    'gates'     => [
                        [
                            'gate_key'               => 'gate_budget_check',
                            'title'                  => 'Budgetfreigabe (Auto-Freigabe bis 500 EUR)',
                            'assignee_type'          => 'role',
                            'assignee_value'         => 'approver',
                            'depends_on_gate_keys'   => [],
                            'auto_approve_condition' => [
                                'field'    => 'estimated_annual_cost',
                                'operator' => 'less_than_or_equal',
                                'value'    => 500,
                            ],
                        ],
                    ],
                ],
            ],
            pdfConfig: ['custom_stages_include_triage' => true],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Kleinstlizenz 250 EUR',
            applicationName: 'MiniPlugin',
            vendorName: 'DevTools Ltd.',
            targetVersion: '1.2',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            businessOwnerUserId: 20,
            technicalOwnerUserId: 22,
            serviceCenterId: 1,
            costCenter: '4000',
            estimatedUsersCount: 2,
            estimatedOneTimeCost: 0.0,
            estimatedAnnualCost: 250.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '20',
            functionalAdminType: 'user',
            functionalAdminValue: '21',
            technicalOwnerType: 'user',
            technicalOwnerValue: '22'
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(
            ProcurementGateStatus::APPROVED,
            $gates[0]->status,
            'Gate mit erfüllter auto_approve_condition (250 <= 500) muss automatisch auf APPROVED gesetzt werden.'
        );

        $updatedReq = $this->procurementService->getRequestById($req->id);
        $this->assertSame(
            ProcurementStatus::APPROVED,
            $updatedReq->status,
            'Antrag muss nach Auto-Freigabe des einzigen Gates direkt im Status APPROVED stehen.'
        );

        $hasAutoAudit = false;
        foreach ($this->auditRepo->logs as $log) {
            if ($log->action === 'procurement.gate.auto_approved') {
                $hasAutoAudit = true;
                break;
            }
        }
        $this->assertTrue($hasAutoAudit, 'Audit-Log muss den Eintrag procurement.gate.auto_approved enthalten.');
    }

    private function testRequiredDocumentCategoriesEnforcement(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Mandatory Docs Blueprint',
            slug: 'mandatory-docs-bp',
            description: 'Erzwingt AVV vor DSB-Freigabe',
            icon: 'file-text',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1_privacy',
                    'title'     => 'Phase 1: Datenschutz',
                    'gates'     => [
                        [
                            'gate_key'                     => 'gate_dsb',
                            'title'                        => 'Datenschutzprüfung (DSB)',
                            'assignee_type'                => 'role',
                            'assignee_value'               => 'revisor',
                            'depends_on_gate_keys'         => [],
                            'required_document_categories' => ['avv_gdpr'],
                        ],
                    ],
                ],
            ],
            pdfConfig: ['custom_stages_include_triage' => true],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Cloud CRM Beschaffung',
            applicationName: 'SalesCloud',
            vendorName: 'CRM Corp',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            businessOwnerUserId: 20,
            technicalOwnerUserId: 22,
            serviceCenterId: 1,
            costCenter: '5000',
            estimatedUsersCount: 50,
            estimatedOneTimeCost: 0.0,
            estimatedAnnualCost: 5000.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '20',
            functionalAdminType: 'user',
            functionalAdminValue: '21',
            technicalOwnerType: 'user',
            technicalOwnerValue: '22'
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);

        // 1. Versuch ohne hochgeladenen AVV -> muss ValidationException werfen
        $exceptionThrown = false;
        try {
            $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: $req->id,
                gateInstanceId: $gates[0]->id,
                actorUserId: 5,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: [],
                conditionsText: null,
                decisionComment: 'Freigabe ohne Dokument versucht',
                aiAssisted: false,
                aiSourceAttachmentIds: []
            ));
        } catch (ValidationException $e) {
            $exceptionThrown = true;
            $this->assertTrue(str_contains($e->getMessage(), 'AVV'), 'Fehlermeldung muss fehlende Kategorie AVV benennen.');
        }
        $this->assertTrue($exceptionThrown, 'Gate-Freigabe ohne Pflichtdokument muss ValidationException werfen.');

        // 2. AVV-Dokument hochladen -> Freigabe muss nun gelingen
        $tmpFile = tempnam(sys_get_temp_dir(), 'avv_test_');
        file_put_contents($tmpFile, 'Auftragsverarbeitungsvertrag nach Art. 28 DSGVO');
        $this->procurementService->uploadAttachment(new UploadProcurementAttachmentDto(
            procurementId: $req->id,
            gateInstanceId: null,
            documentCategory: ProcurementDocumentCategory::AVV_GDPR,
            originalFilename: 'AVV_CRM_Corp.txt',
            mimeType: 'text/plain',
            fileSizeBytes: (int) filesize($tmpFile),
            tmpFilePath: $tmpFile,
            uploadedByUserId: 10
        ));
        @unlink($tmpFile);

        $decidedReq = $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req->id,
            gateInstanceId: $gates[0]->id,
            actorUserId: 5,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: [],
            conditionsText: null,
            decisionComment: 'AVV geprüft und freigegeben',
            aiAssisted: false,
            aiSourceAttachmentIds: []
        ));
        $this->assertSame(ProcurementStatus::APPROVED, $decidedReq->status, 'Mit vorhandenem Pflichtdokument muss das Gate freigegeben werden.');
    }

    private function testConfigurableGoLiveTransitionMandatoryArtifacts(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Strict Transition Blueprint',
            slug: 'strict-transition-bp',
            description: 'Erzwingt CMDB-CI und Rollout-Change bei Betriebsüberführung',
            icon: 'shield',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1_quick',
                    'title'     => 'Phase 1: Schnellprüfung',
                    'gates'     => [
                        [
                            'gate_key'               => 'gate_quick',
                            'title'                  => 'Schnellfreigabe',
                            'assignee_type'          => 'role',
                            'assignee_value'         => 'approver',
                            'depends_on_gate_keys'   => [],
                            'auto_approve_condition' => [
                                'field'    => 'estimated_annual_cost',
                                'operator' => 'greater_than_or_equal',
                                'value'    => 0,
                            ],
                        ],
                    ],
                ],
            ],
            pdfConfig: [
                'custom_stages_include_triage' => true,
                'transition_config'            => [
                    'create_cmdb_ci'          => ['default' => true, 'required' => true],
                    'create_sam_contract'     => ['default' => false, 'required' => false],
                    'create_sam_license_pool' => ['default' => false, 'required' => false],
                    'create_rollout_change'   => ['default' => true, 'required' => true],
                ],
            ],
            defaultServiceCenterId: 1,
            isActive: true
        ), 1);

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Transition Pflicht-Test',
            applicationName: 'CoreService',
            vendorName: 'Infra GmbH',
            targetVersion: '3.0',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            requesterUserId: 10,
            businessOwnerUserId: 20,
            technicalOwnerUserId: 22,
            serviceCenterId: 1,
            costCenter: '6000',
            estimatedUsersCount: 10,
            estimatedOneTimeCost: 0.0,
            estimatedAnnualCost: 100.0,
            currency: 'EUR',
            intakeData: [],
            submitImmediately: true,
            businessOwnerType: 'user',
            businessOwnerValue: '20',
            functionalAdminType: 'user',
            functionalAdminValue: '21',
            technicalOwnerType: 'user',
            technicalOwnerValue: '22'
        ));

        // Versuch ohne Pflicht-Artefakt createRolloutChange -> muss ValidationException werfen
        $thrown = false;
        try {
            $this->procurementService->executeTransition(new ExecuteProcurementTransitionDto(
                procurementId: $req->id,
                createCmdbCi: true,
                cmdbCiType: 'software',
                cmdbCriticality: 'medium',
                createSamContract: false,
                createSamLicensePool: false,
                licenseMetric: 'named_user',
                createRolloutChange: false,
                actorUserId: 1
            ));
        } catch (ValidationException $e) {
            $thrown = true;
            $this->assertTrue(str_contains($e->getMessage(), 'CHG#'), 'Fehlermeldung muss fehlenden Rollout-Change (CHG#) benennen.');
        }
        $this->assertTrue($thrown, 'Verstoß gegen transition_config.required muss ValidationException auslösen.');
    }

    private function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException('F-056 Assertion fehlgeschlagen: ' . $msg);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'F-056 Assertion fehlgeschlagen: ' . $msg .
                ' | Erwartet: ' . var_export($expected, true) .
                ' | Aktuell: ' . var_export($actual, true)
            );
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new FlexibleBlueprintWorkflowAndTriageTest())->runAll();
}
