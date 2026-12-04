<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementTestCase;
use App\Models\AuditLog;
use App\Repositories\AuditLogRepository;
use App\Services\AppProcurementPdfService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-052: Standardisierung des Beschaffungs- & Compliance-PDF-Dossiers.
 */
class ProcurementStandardizedDossierPdfTest
{
    private MockPdfPdo $pdo;
    private MockPdfAuditRepo $auditRepo;
    private AppProcurementPdfService $pdfService;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testDefaultPdfSettings();

        $this->setUp();
        $this->testSavePdfSettingsPersistsAndAudits();

        $this->setUp();
        $this->testGenerateDossierPdfContainsAllStandardChaptersAndNoSignatures();

        $this->setUp();
        $this->testGenerateDossierPdfIncludesAuditLogChronology();

        $this->setUp();
        $this->testGenerateDossierPdfWithTestCasesAndDetailedProtocols();

        $this->setUp();
        $this->testGenerateDossierPdfWithPlannedTestCasesFallbackFromBlueprint();

        $this->setUp();
        $this->testGenerateDossierPdfWrapsLongInputsWithoutTruncation();

        echo "[OK] ProcurementStandardizedDossierPdfTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->pdo        = new MockPdfPdo();
        $this->auditRepo  = new MockPdfAuditRepo($this->pdo);
        $this->clock      = new SystemClock();
        $this->pdfService = new AppProcurementPdfService($this->clock, $this->pdo, $this->auditRepo);
    }

    private function testDefaultPdfSettings(): void
    {
        $settings = $this->pdfService->getPdfSettings();
        $this->assertSame(AppProcurementPdfService::DEFAULT_TITLE, $settings['document_title']);
        $this->assertSame(AppProcurementPdfService::DEFAULT_SUBTITLE, $settings['document_subtitle']);
        $this->assertSame(AppProcurementPdfService::DEFAULT_FOOTER, $settings['footer_text']);
    }

    private function testSavePdfSettingsPersistsAndAudits(): void
    {
        $dto = new SaveProcurementPdfSettingsDto(
            documentTitle:    'Unternehmensweites Freigabedossier Enterprise',
            documentSubtitle: 'Audit-geprüfter Nachweis nach ISO 27001',
            footerText:       'Firma GmbH | Vorgang: {request_number}',
        );

        $this->pdfService->savePdfSettings($dto, 42, '192.168.1.100', 'PHPUnit');

        $updated = $this->pdfService->getPdfSettings();
        $this->assertSame('Unternehmensweites Freigabedossier Enterprise', $updated['document_title']);
        $this->assertSame('Audit-geprüfter Nachweis nach ISO 27001', $updated['document_subtitle']);
        $this->assertSame('Firma GmbH | Vorgang: {request_number}', $updated['footer_text']);

        $this->assertCount(1, $this->auditRepo->records);
        $rec = $this->auditRepo->records[0];
        $this->assertSame(42, $rec->actorUserId);
        $this->assertSame('system_settings', $rec->entityType);
        $this->assertSame('procurement.pdf_settings.updated', $rec->action);
    }

    private function testGenerateDossierPdfContainsAllStandardChaptersAndNoSignatures(): void
    {
        $request = new AppProcurementRequest(
            id:                     10,
            requestNumber:          'APP-2026-00010',
            blueprintId:            1,
            title:                  'Test Procurement Application',
            applicationName:        'CloudApp Pro',
            vendorName:             'CloudVendor AG',
            targetVersion:          '3.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'review',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             'IT-42',
            estimatedUsersCount:    50,
            estimatedOneTimeCost:   1200.0,
            estimatedAnnualCost:    6000.0,
            currency:               'EUR',
            intakeData:             ['business_need' => 'Erfassung von Kundenanfragen'],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: 'Nur mit aktivierter MFA betreiben.',
            linkedCmdbCiId:         101,
            linkedContractId:       201,
            linkedLicenseId:        301,
            linkedChangeTicketId:   401,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-01 09:30:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completionRecipients:   ['isb@firma.de'],
            slaProfileId:           null,
            slaPausedAt:            null,
            totalSlaPauseMinutes:   0,
            businessOwnerType:      'user',
            businessOwnerValue:     '1',
            functionalAdminUserId:  null,
            functionalAdminType:    'user',
            functionalAdminValue:   '3',
            technicalOwnerType:     'user',
            technicalOwnerValue:    '2',
            targetCiType:           'software',
            replacesProcurementId:  null,
            blueprintName:          'SaaS Cloud Onboarding',
            requesterName:          'Max Requester',
            businessOwnerName:      'Max Mustermann',
            functionalAdminName:    'Erika Muster',
            technicalOwnerName:     'Admin User',
            serviceCenterName:      'Zentrale IT',
        );

        $gate1 = new AppProcurementGateInstance(
            id:                    1,
            procurementId:         10,
            stageKey:              'stage_arch',
            stageTitle:            'Architektur & IT-Sicherheit',
            stageOrder:            1,
            gateKey:               'gate_sec',
            gateTitle:             'ISB & Datenschutz',
            gateOrder:             1,
            dependsOnGateKeys:     [],
            assigneeType:          'role',
            assigneeValue:         'revisor',
            status:                ProcurementGateStatus::APPROVED,
            formSchema:            [['key' => 'toms_checked', 'label' => 'TOMs geprüft']],
            formData:              ['toms_checked' => 'yes'],
            conditionsText:        'Regelmäßiges Audit durchführen',
            decisionComment:       'Freigabe unter Vorbehalt',
            aiAssisted:            false,
            aiSourceAttachmentIds: [],
            decidedByUserId:       2,
            onBehalfOfUserId:      null,
            activatedAt:           new DateTimeImmutable('2026-11-01 10:05:00', new DateTimeZone('UTC')),
            decidedAt:             new DateTimeImmutable('2026-11-01 11:00:00', new DateTimeZone('UTC')),
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:             new DateTimeImmutable('2026-11-01 11:00:00', new DateTimeZone('UTC')),
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 1,
            slaTargetMinutes:      null,
            slaDueAt:              null,
            isAdhoc:               false,
            reopenedCount:         0,
            reopenedAt:            null,
            reopenedByUserId:      null,
            decidedByName:         'Prüfer ISB',
        );

        $gateSkipped = new AppProcurementGateInstance(
            id:                    2,
            procurementId:         10,
            stageKey:              'stage_arch',
            stageTitle:            'Architektur & IT-Sicherheit',
            stageOrder:            1,
            gateKey:               'gate_br',
            gateTitle:             'Betriebsrat Mitbestimmung',
            gateOrder:             2,
            dependsOnGateKeys:     [],
            assigneeType:          'role',
            assigneeValue:         'teamlead',
            status:                ProcurementGateStatus::SKIPPED_BY_CONDITION,
            formSchema:            [],
            formData:              [],
            conditionsText:        null,
            decisionComment:       null,
            aiAssisted:            false,
            aiSourceAttachmentIds: [],
            decidedByUserId:       null,
            onBehalfOfUserId:      null,
            activatedAt:           null,
            decidedAt:             null,
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 0,
        );

        $attachment = new AppProcurementAttachment(
            id:                   1,
            procurementId:        10,
            gateInstanceId:       1,
            uploadedByUserId:     1,
            documentCategory:     ProcurementDocumentCategory::TOMS_SECURITY,
            originalFilename:     'TOMs_CloudVendor.pdf',
            storagePath:          '/storage/attachments/test.pdf',
            mimeType:             'application/pdf',
            fileSizeBytes:        102400,
            sha256Hash:           'abc123def4567890123456789012345678901234567890123456789012345678',
            extractedText:        null,
            extractionStatus:     'none',
            createdAt:            new DateTimeImmutable('2026-11-01 10:10:00', new DateTimeZone('UTC')),
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [$gate1, $gateSkipped],
            attachments:     [$attachment],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [],
            auditLogs:       []
        );

        $this->assertStringStartsWith('%PDF-1.4', $pdfBytes);
        $this->assertStringEndsWith('%%EOF', trim($pdfBytes));

        // Alle 9 Standard-Kapitel müssen enthalten sein
        $this->assertStringContains('1. Steckbrief', $pdfBytes);
        $this->assertStringContains('2. Fachliche', $pdfBytes);
        $this->assertStringContains('3. Ergebnisse', $pdfBytes);
        $this->assertStringContains('4. Zusammenfassung verbindlicher Betriebsauflagen', $pdfBytes);
        $this->assertStringContains('5. Revisionssichere Freigabe', $pdfBytes);
        $this->assertStringContains('6. Test- &', $pdfBytes);
        $this->assertStringContains('7. Dokumentierte', $pdfBytes);
        $this->assertStringContains('8. Verkn', $pdfBytes);
        $this->assertStringContains('9. Chronologie', $pdfBytes);

        // Übersprungenes Gate muss aufgeführt sein
        $this->assertStringContains('Automatisch', $pdfBytes);

        // Standard-Vermerke bei leeren Abschnitten müssen vorhanden sein
        $this->assertStringContains('Keine gesonderten', $pdfBytes);
        $this->assertStringContains('Keine', $pdfBytes);

        // Kein Signaturblock
        $this->assertStringNotContains('Datum / Unterschrift / Freigabe', $pdfBytes);

        // Verknüpfte Betriebs-Artefakte müssen eigenständige Change-ID statt Legacy-Ticket-ID ausweisen
        $this->assertStringContains('Change-ID #401', $pdfBytes);
        $this->assertStringNotContains('Ticket-ID #401', $pdfBytes);

        // Kryptografisches Siegel vorhanden
        $this->assertStringContains('Kryptografischer Dossier-Pr', $pdfBytes);
    }

    private function testGenerateDossierPdfIncludesAuditLogChronology(): void
    {
        $request = new AppProcurementRequest(
            id:                     10,
            requestNumber:          'APP-2026-00010',
            blueprintId:            1,
            title:                  'Audit Chronology Test',
            applicationName:        'AuditApp',
            vendorName:             'AuditVendor',
            targetVersion:          '1.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::COMPLETED,
            currentStageKey:        'done',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             null,
            estimatedUsersCount:    null,
            estimatedOneTimeCost:   null,
            estimatedAnnualCost:    null,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            null,
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-01 09:00:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completionRecipients:   [],
            slaProfileId:           null,
            slaPausedAt:            null,
            totalSlaPauseMinutes:   0,
            businessOwnerType:      'user',
            businessOwnerValue:     '',
            functionalAdminUserId:  null,
            functionalAdminType:    'user',
            functionalAdminValue:   '',
            technicalOwnerType:     'user',
            technicalOwnerValue:    '',
            targetCiType:           'software',
            replacesProcurementId:  null,
            blueprintName:          'SaaS Blueprint',
            requesterName:          'Max Requester',
        );

        $auditLog1 = new AuditLog(
            id:            1,
            actorUserId:   1,
            actorUsername: 'mrequester',
            actorFullName: 'Max Requester',
            entityType:    'app_procurement_request',
            entityId:      10,
            action:        'procurement.submitted',
            oldValues:     ['status' => 'draft'],
            newValues:     ['status' => 'in_review'],
            ipAddress:     '127.0.0.1',
            userAgent:     'CLI',
            createdAt:     new DateTimeImmutable('2026-11-01 09:30:00', new DateTimeZone('UTC')),
        );

        $auditLog2 = new AuditLog(
            id:            2,
            actorUserId:   2,
            actorUsername: 'admin',
            actorFullName: 'System Admin',
            entityType:    'app_procurement_request',
            entityId:      10,
            action:        'procurement.transition.executed',
            oldValues:     ['status' => 'in_review'],
            newValues:     ['status' => 'completed'],
            ipAddress:     '127.0.0.1',
            userAgent:     'CLI',
            createdAt:     new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [],
            auditLogs:       [$auditLog1, $auditLog2]
        );

        $this->assertStringContains('9. Chronologie', $pdfBytes);
        $this->assertStringContains('Statuswechsel: draft -> in_review', $pdfBytes);
        $this->assertStringContains('Statuswechsel: in_review -> completed', $pdfBytes);
        $this->assertStringContains('Max Requester', $pdfBytes);
        $this->assertStringContains('System Admin', $pdfBytes);
    }

    private function testGenerateDossierPdfWithTestCasesAndDetailedProtocols(): void
    {
        $request = new AppProcurementRequest(
            id:                     25,
            requestNumber:          'ANF-2026-00025',
            blueprintId:            1,
            title:                  'Qualitätssicherungstest CollabSuite',
            applicationName:        'CollabSuite Pro',
            vendorName:             'CollabCorp',
            targetVersion:          '3.5.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'stage_3_testing',
            requesterUserId:        1,
            businessOwnerUserId:    2,
            technicalOwnerUserId:   3,
            serviceCenterId:        1,
            costCenter:             'IT-SEC-100',
            estimatedUsersCount:    50,
            estimatedOneTimeCost:   1200.00,
            estimatedAnnualCost:    6000.00,
            currency:               'EUR',
            intakeData:             ['cloud_hosting' => 'yes'],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable('2026-11-02 08:30:00', new DateTimeZone('UTC')),
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-02 09:00:00', new DateTimeZone('UTC')),
        );

        $testGate = new AppProcurementGateInstance(
            id:                    5,
            procurementId:         25,
            stageKey:              'stage_3_testing',
            stageTitle:            'Phase 3: Test & QS',
            stageOrder:            3,
            gateKey:               'test_technical',
            gateTitle:             'Technischer Test & Bereitstellung',
            gateOrder:             1,
            dependsOnGateKeys:     [],
            assigneeType:          'role',
            assigneeValue:         'agent',
            status:                ProcurementGateStatus::APPROVED,
            slaTargetMinutes:      2880,
            slaDueAt:              null,
            isAdhoc:               false,
            reopenedCount:         0,
            formSchema:            [],
            formData:              ['summary' => 'Technischer Testlauf vollständig durchgeführt.'],
            conditionsText:        null,
            decisionComment:       'Freigabe nach erfolgreichem Testlauf.',
            aiAssisted:            false,
            aiSourceAttachmentIds: [],
            decidedByUserId:       3,
            decidedByName:         'Max Testleiter',
            onBehalfOfUserId:      null,
            activatedAt:           new DateTimeImmutable('2026-11-02 08:35:00', new DateTimeZone('UTC')),
            decidedAt:             new DateTimeImmutable('2026-11-02 11:30:00', new DateTimeZone('UTC')),
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:             new DateTimeImmutable('2026-11-02 11:30:00', new DateTimeZone('UTC')),
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 1,
        );

        $screenshot = new AppProcurementAttachment(
            id:               99,
            procurementId:    25,
            gateInstanceId:   5,
            uploadedByUserId: 3,
            documentCategory: ProcurementDocumentCategory::GENERAL,
            originalFilename: 'sso_login_success.png',
            storagePath:      '/storage/attachments/sso.png',
            mimeType:         'image/png',
            fileSizeBytes:    204800,
            sha256Hash:       'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
            extractedText:    null,
            extractionStatus: 'none',
            createdAt:        new DateTimeImmutable('2026-11-02 10:00:00', new DateTimeZone('UTC')),
        );

        $tc1 = new AppProcurementTestCase(
            id:               101,
            procurementId:    25,
            gateInstanceId:   5,
            sortOrder:        1,
            testCaseTitle:    'SSO- & MFA-Authentifizierung',
            expectedBehavior: 'Erfolgreicher Login via Unternehmens-SSO (OIDC/SAML)',
            testStatus:       \App\Enums\ProcurementTestStatus::PASSED,
            actualResult:     'SAML-Response fehlerfrei validiert, Claims korrekt zugewiesen.',
            executedByUserId: 3,
            executedAt:       new DateTimeImmutable('2026-11-02 10:15:00', new DateTimeZone('UTC')),
            createdByUserId:  1,
            createdAt:        new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:        new DateTimeImmutable('2026-11-02 10:15:00', new DateTimeZone('UTC')),
            executedByName:   'Max Testleiter',
            createdByName:    'Antragsteller Alex',
            screenshots:      [$screenshot]
        );

        $tc2 = new AppProcurementTestCase(
            id:               102,
            procurementId:    25,
            gateInstanceId:   5,
            sortOrder:        2,
            testCaseTitle:    'Last- und Performance-Prüfung',
            expectedBehavior: 'Antwortzeit unter 200ms bei 50 parallelen Requests',
            testStatus:       \App\Enums\ProcurementTestStatus::FAILED,
            actualResult:     'Ladezeit lag im Schnitt bei 850ms (Schwellwert überschritten).',
            executedByUserId: 3,
            executedAt:       new DateTimeImmutable('2026-11-02 10:45:00', new DateTimeZone('UTC')),
            createdByUserId:  1,
            createdAt:        new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:        new DateTimeImmutable('2026-11-02 10:45:00', new DateTimeZone('UTC')),
            executedByName:   'Max Testleiter',
            createdByName:    'Antragsteller Alex',
            screenshots:      []
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [$testGate],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [$tc1, $tc2],
            auditLogs:       []
        );

        // Prüfung Kapitel 3: Gate-Block muss Prüfentscheidung und Test-Zusammenfassung enthalten
        $this->assertStringContains('3. Ergebnisse', $pdfBytes);
        $this->assertStringContains('Max Testleiter', $pdfBytes);
        $this->assertStringContains('02.11.2026 11:30 UTC', $pdfBytes);
        $this->assertStringContains('Kapitel 6', $pdfBytes);
        $this->assertStringContains('2 Testf', $pdfBytes);
        $this->assertStringContains('1 bestanden', $pdfBytes);
        $this->assertStringContains('1 fehlgeschlagen', $pdfBytes);

        // Prüfung Kapitel 6: Test- & Qualitätssicherungs-Protokoll
        $this->assertStringContains('6. Test- &', $pdfBytes);
        $this->assertStringContains('Gesamt: 2 Testf', $pdfBytes);
        $this->assertStringContains('Bestanden: 1', $pdfBytes);
        $this->assertStringContains('Fehlgeschlagen: 1', $pdfBytes);
        $this->assertStringContains('Freigabeschnittstelle gesperrt: 1 Testfall', $pdfBytes);

        // Details der einzelnen Testfälle
        $this->assertStringContains('SSO- & MFA-Authentifizierung', $pdfBytes);
        $this->assertStringContains('Max Testleiter', $pdfBytes);
        $this->assertStringContains('02.11.2026 10:15 UTC', $pdfBytes);
        $this->assertStringContains('Soll-Verhalten', $pdfBytes);
        $this->assertStringContains('SAML-Response fehlerfrei validiert', $pdfBytes);
        $this->assertStringContains('sso_login_success.png', $pdfBytes);

        $this->assertStringContains('Last- und Performance-Pr', $pdfBytes);
        $this->assertStringContains('Antwortzeit unter 200ms', $pdfBytes);
        $this->assertStringContains('850ms', $pdfBytes);
    }

    private function testGenerateDossierPdfWithPlannedTestCasesFallbackFromBlueprint(): void
    {
        $blueprintSnapshot = [
            'stages_definition' => [
                [
                    'stage_key'   => 'stage_3_test',
                    'stage_title' => 'Phase 3: Integration & Test',
                    'gates'       => [
                        [
                            'gate_key'           => 'test_functional',
                            'gate_title'         => 'Fachlicher Integrationstest',
                            'default_test_cases' => [
                                [
                                    'title'    => 'End-to-End Datenexport nach CSV/Excel',
                                    'expected' => 'Alle gefilterten Datensätze werden ohne Zeichenverlust exportiert',
                                ],
                                [
                                    'title'    => 'Mandanten-Datentrennung',
                                    'expected' => 'Benutzer aus Mandant A können keine Daten aus Mandant B einsehen',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $request = new AppProcurementRequest(
            id:                     30,
            requestNumber:          'ANF-2026-00030',
            blueprintId:            2,
            title:                  'Testfall-Blueprint-Fallback CollabSuite',
            applicationName:        'CollabSuite Enterprise',
            vendorName:             'CollabCorp',
            targetVersion:          '4.0.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'stage_1_triage',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             null,
            estimatedUsersCount:    null,
            estimatedOneTimeCost:   null,
            estimatedAnnualCost:    null,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      $blueprintSnapshot,
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable('2026-11-03 14:00:00', new DateTimeZone('UTC')),
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-03 14:00:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-03 14:00:00', new DateTimeZone('UTC')),
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [],
            auditLogs:       []
        );

        $this->assertStringContains('6. Test- &', $pdfBytes);
        $this->assertStringContains('2 Testf', $pdfBytes);
        $this->assertStringContains('ausstehend', $pdfBytes);
        $this->assertStringContains('End-to-End Datenexport nach CSV/Excel', $pdfBytes);
        $this->assertStringContains('Mandanten-Datentrennung', $pdfBytes);
        $this->assertStringContains('Mandant A', $pdfBytes);
    }

    private function testGenerateDossierPdfWrapsLongInputsWithoutTruncation(): void
    {
        $longAppName    = 'Enterprise Cloud Collaboration & Document Governance Suite International Edition';
        $longVendorName = 'Global Enterprise Software Solutions & Cloud Infrastructure Services Holding GmbH';
        $longIntakeText = 'Dies ist eine sehr ausführliche fachliche Begründung mit mehreren Sätzen, die sicherstellt, '
            . 'dass lange Eingabefelder im PDF-Dossier sauber über mehrere Zeilen umgebrochen werden und am Ende '
            . 'der vollständige Schlusssatz erhalten bleibt: ENDE_MARKER_INTAKE_VOLLSTAENDIG.';

        $request = new AppProcurementRequest(
            id:                     40,
            requestNumber:          'ANF-2026-00040',
            blueprintId:            1,
            title:                  'Umfassendes Beschaffungsvorhaben für die unternehmensweite Kollaborationsplattform',
            applicationName:        $longAppName,
            vendorName:             $longVendorName,
            targetVersion:          '2026.4 Enterprise LTS Build 9981',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::APPROVED_WITH_CONDITIONS,
            currentStageKey:        'stage_2',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             'KST-IT-ENTERPRISE-2026-GLOBAL',
            estimatedUsersCount:    1250,
            estimatedOneTimeCost:   15000.0,
            estimatedAnnualCost:    48000.0,
            currency:               'EUR',
            intakeData:             ['detailed_business_case' => $longIntakeText],
            blueprintSnapshot:      [
                'intake_form_schema' => [
                    ['key' => 'detailed_business_case', 'label' => 'Ausführliche fachliche Begründung und Wirtschaftlichkeitsbetrachtung'],
                ],
            ],
            finalDecisionSummary:   null,
            compiledConditionsText: 'Verpflichtende Nutzung von SSO mit Hardware-Token sowie jährliche Rezertifizierung bis ENDE_MARKER_AUFLAGEN.',
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable('2026-11-10 08:00:00', new DateTimeZone('UTC')),
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-10 07:30:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-10 09:00:00', new DateTimeZone('UTC')),
            businessOwnerType:      'position',
            businessOwnerValue:     '77',
            blueprintName:          'Konzernweiter Standard-Prüfprozess für geschäftskritische Cloud-Anwendungen',
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [
                'positions' => [
                    77 => 'Hauptabteilungsleitung Digitale Transformation & Enterprise Architecture (HAL-DT-EA)',
                ],
            ],
            testCases:       [],
            auditLogs:       []
        );

        // Sowohl Anfang als auch Ende langer Steckbrief-Werte müssen ohne "..."-Abschneiden im PDF stehen
        $this->assertStringContains('International Edition', $pdfBytes);
        $this->assertStringContains('Holding GmbH', $pdfBytes);
        $this->assertStringContains('HAL-DT-EA', $pdfBytes);
        $this->assertStringContains('ENDE_MARKER_INTAKE_VOLLSTAENDIG', $pdfBytes);
        $this->assertStringContains('ENDE_MARKER_AUFLAGEN', $pdfBytes);
        $this->assertStringContains('/BaseFont /Courier', $pdfBytes);
    }

    private function assertSame(mixed $expected, mixed $actual): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf('Failed asserting that %s matches expected %s', var_export($actual, true), var_export($expected, true)));
        }
    }

    private function assertCount(int $expectedCount, array $array): void
    {
        $this->assertions++;
        $actualCount = count($array);
        if ($actualCount !== $expectedCount) {
            throw new RuntimeException(sprintf('Failed asserting that array count %d matches expected %d', $actualCount, $expectedCount));
        }
    }

    private function assertStringStartsWith(string $prefix, string $str): void
    {
        $this->assertions++;
        if (!str_starts_with($str, $prefix)) {
            throw new RuntimeException(sprintf('Failed asserting that string starts with %s', $prefix));
        }
    }

    private function assertStringEndsWith(string $suffix, string $str): void
    {
        $this->assertions++;
        if (!str_ends_with($str, $suffix)) {
            throw new RuntimeException(sprintf('Failed asserting that string ends with %s', $suffix));
        }
    }

    private function assertStringContains(string $needle, string $haystack): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(sprintf('Failed asserting that string contains %s', $needle));
        }
    }

    private function assertStringNotContains(string $needle, string $haystack): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException(sprintf('Failed asserting that string DOES NOT contain %s', $needle));
        }
    }
}

class MockPdfPdo extends PDO
{
    /** @var array<string, string> */
    public array $settings = [];

    public function __construct() {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): false|MockPdfPdoStmt
    {
        return new MockPdfPdoStmt($this->settings);
    }

    public function prepare(string $query, array $options = []): false|MockPdfPdoPreparedStmt
    {
        return new MockPdfPdoPreparedStmt($this);
    }
}

class MockPdfPdoStmt
{
    private array $rows = [];
    private int $idx = 0;

    public function __construct(array $settings)
    {
        foreach ($settings as $k => $v) {
            $this->rows[] = ['setting_key' => $k, 'setting_value' => $v];
        }
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT): false|array
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }
}

class MockPdfPdoPreparedStmt
{
    public function __construct(private MockPdfPdo $pdo) {}

    public function execute(?array $params = null): bool
    {
        if ($params !== null && isset($params[':key'], $params[':val'])) {
            $this->pdo->settings[$params[':key']] = (string) $params[':val'];
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return 0; // Simulate initial insert
    }
}

class MockPdfAuditRepo extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $records = [];

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
    }

    public function record(RecordAuditLogDto $dto): int
    {
        $this->records[] = $dto;
        return count($this->records);
    }
}
