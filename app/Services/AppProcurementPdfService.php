<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementTestStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementTestCase;
use App\Models\AuditLog;
use App\Repositories\AuditLogRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Zero-Dependency Native PDF Generator (ISO 32000-1 PDF 1.4) für das
 * ausführliche Anwendungsbeschaffungs-, Compliance- & Freigabedossier (F-046 / F-052).
 */
class AppProcurementPdfService
{
    public const DEFAULT_TITLE    = 'Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung';
    public const DEFAULT_SUBTITLE = 'Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) & DSGVO';
    public const DEFAULT_FOOTER   = 'ServiceAnker Compliance-Dossier | Vorgang: {request_number}';

    private ClockInterface $clock;
    private ?PDO $pdo = null;
    private ?AuditLogRepository $auditLogRepository = null;
    private DateTimeZone $utc;
    private string $currentFooterTemplate = self::DEFAULT_FOOTER;

    /** @var list<string> */
    private array $pages = [];
    private string $currentStream = '';
    private float $cursorY = 770.0;
    /** @var array<string, array<int|string, string>> */
    private array $assigneeLookups = [];

    public function __construct(
        ?ClockInterface $clock = null,
        ?PDO $pdo = null,
        ?AuditLogRepository $auditLogRepository = null
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->utc   = new DateTimeZone('UTC');

        if ($pdo !== null) {
            $this->pdo = $pdo;
        } else {
            try {
                $this->pdo = Database::getConnection();
            } catch (Throwable) {
                $this->pdo = null;
            }
        }

        if ($auditLogRepository !== null) {
            $this->auditLogRepository = $auditLogRepository;
        } elseif ($this->pdo !== null) {
            $this->auditLogRepository = new AuditLogRepository($this->pdo);
        }
    }

    /**
     * Ermittelt die zentralen PDF-Dossier-Vorgaben aus den Systemeinstellungen.
     *
     * @return array{document_title: string, document_subtitle: string, footer_text: string}
     */
    public function getPdfSettings(): array
    {
        $settings = [
            'document_title'    => self::DEFAULT_TITLE,
            'document_subtitle' => self::DEFAULT_SUBTITLE,
            'footer_text'       => self::DEFAULT_FOOTER,
        ];

        if ($this->pdo === null) {
            return $settings;
        }

        try {
            $stmt = $this->pdo->query("SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` LIKE 'procurement.pdf_%'");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = (string) $row['setting_key'];
                $val = trim((string) ($row['setting_value'] ?? ''));
                if ($key === 'procurement.pdf_document_title' && $val !== '') {
                    $settings['document_title'] = $val;
                } elseif ($key === 'procurement.pdf_document_subtitle' && $val !== '') {
                    $settings['document_subtitle'] = $val;
                } elseif ($key === 'procurement.pdf_footer_text' && $val !== '') {
                    $settings['footer_text'] = $val;
                }
            }
        } catch (Throwable) {
            // Fallback auf Standardwerte
        }

        return $settings;
    }

    /**
     * Speichert die zentralen PDF-Dossier-Vorgaben revisionssicher in system_settings und audit_logs.
     */
    public function savePdfSettings(
        SaveProcurementPdfSettingsDto $dto,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        if ($this->pdo === null) {
            return;
        }

        $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $oldSettings = $this->getPdfSettings();

        $pairs = [
            'procurement.pdf_document_title'    => trim($dto->documentTitle) !== '' ? trim($dto->documentTitle) : self::DEFAULT_TITLE,
            'procurement.pdf_document_subtitle' => trim($dto->documentSubtitle) !== '' ? trim($dto->documentSubtitle) : self::DEFAULT_SUBTITLE,
            'procurement.pdf_footer_text'       => trim($dto->footerText) !== '' ? trim($dto->footerText) : self::DEFAULT_FOOTER,
        ];

        foreach ($pairs as $key => $val) {
            $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
            $checkStmt->execute([':key' => $key]);
            if (((int) $checkStmt->fetchColumn()) > 0) {
                $upd = $this->pdo->prepare("UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key");
                $upd->execute([':val' => $val, ':updated_at' => $nowStr, ':key' => $key]);
            } else {
                $ins = $this->pdo->prepare("INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES (:key, :val, :created_at, :updated_at)");
                $ins->execute([':key' => $key, ':val' => $val, ':created_at' => $nowStr, ':updated_at' => $nowStr]);
            }
        }

        if ($this->auditLogRepository !== null) {
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'procurement.pdf_settings.updated',
                oldValues:   $oldSettings,
                newValues:   [
                    'document_title'    => $pairs['procurement.pdf_document_title'],
                    'document_subtitle' => $pairs['procurement.pdf_document_subtitle'],
                    'footer_text'       => $pairs['procurement.pdf_footer_text'],
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));
        }
    }

    /**
     * Erzeugt das vollständige, mehrseitige PDF-Dossier als Binärstring (%PDF-1.4 ... %%EOF).
     *
     * @param list<AppProcurementGateInstance> $gates
     * @param list<AppProcurementAttachment> $attachments
     * @param list<\App\Models\AppProcurementGateVote> $votes
     * @param list<\App\Models\AppProcurementClarification> $clarifications
     * @param array<string, array<int|string, string>> $assigneeLookups
     * @param list<AppProcurementTestCase> $testCases
     * @param list<AuditLog> $auditLogs
     */
    public function generateDossierPdf(
        AppProcurementRequest $request,
        array $gates = [],
        array $attachments = [],
        array $votes = [],
        array $clarifications = [],
        array $assigneeLookups = [],
        array $testCases = [],
        array $auditLogs = []
    ): string {
        $this->pages = [];
        $this->assigneeLookups = $assigneeLookups;
        $this->resolveAssigneeLookups();

        // Automatische Datenbank-Fallbacks für vollständige Detailtiefe (auch bei partiellem Aufruf)
        if ($gates === [] && $this->pdo !== null) {
            try {
                $gateRepo = new \App\Repositories\AppProcurementGateRepository($this->pdo);
                $gates = $gateRepo->findByProcurementId($request->id);
            } catch (Throwable) {
                $gates = [];
            }
        }

        if ($attachments === [] && $this->pdo !== null) {
            try {
                $procRepo = new \App\Repositories\AppProcurementRepository($this->pdo);
                $attachments = $procRepo->findAttachmentsByProcurementId($request->id);
            } catch (Throwable) {
                $attachments = [];
            }
        }

        if ($votes === [] && $this->pdo !== null) {
            try {
                $gateRepo = new \App\Repositories\AppProcurementGateRepository($this->pdo);
                $votes = $gateRepo->findVotesByProcurementId($request->id);
            } catch (Throwable) {
                $votes = [];
            }
        }

        if ($clarifications === [] && $this->pdo !== null) {
            try {
                $gateRepo = new \App\Repositories\AppProcurementGateRepository($this->pdo);
                $clarifications = $gateRepo->findClarificationsByProcurementId($request->id);
            } catch (Throwable) {
                $clarifications = [];
            }
        }

        if ($testCases === [] && $this->pdo !== null) {
            try {
                $tcRepo = new \App\Repositories\AppProcurementTestCaseRepository($this->pdo);
                $testCases = $tcRepo->findByProcurementId($request->id);
            } catch (Throwable) {
                $testCases = [];
            }
        }

        // Vordefinierte Standard-Testfälle aus dem Blueprint-Snapshot extrahieren (falls noch keine Testfälle in DB angelegt wurden)
        $plannedTestCases = [];
        if ($testCases === []) {
            $stagesDef = $request->blueprintSnapshot['stages_definition'] ?? ($request->blueprintSnapshot['stages'] ?? []);
            if (is_array($stagesDef)) {
                foreach ($stagesDef as $sDef) {
                    $gList = $sDef['gates'] ?? [];
                    if (is_array($gList)) {
                        foreach ($gList as $gDef) {
                            $gTitle = (string) ($gDef['gate_title'] ?? ($gDef['title'] ?? 'QS-Gate'));
                            $dTestCases = $gDef['default_test_cases'] ?? [];
                            if (is_array($dTestCases)) {
                                foreach ($dTestCases as $dtc) {
                                    $tcTitle = trim((string) ($dtc['title'] ?? ''));
                                    if ($tcTitle !== '') {
                                        $plannedTestCases[] = [
                                            'title'      => $tcTitle,
                                            'expected'   => trim((string) ($dtc['expected'] ?? '')),
                                            'gate_title' => $gTitle,
                                        ];
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        $testCasesByGate = [];
        foreach ($testCases as $tc) {
            $testCasesByGate[$tc->gateInstanceId][] = $tc;
        }

        $this->startNewPage($request);

        $settings = $this->getPdfSettings();
        $docTitle    = $settings['document_title'];
        $docSubtitle = $settings['document_subtitle'];
        $this->currentFooterTemplate = $settings['footer_text'];

        if ($auditLogs === [] && $this->auditLogRepository !== null) {
            try {
                $filter = new AuditLogFilterDto(
                    entityType: 'app_procurement_request',
                    entityId:   $request->id,
                    limit:      200,
                );
                $auditLogs = $this->auditLogRepository->findByFilter($filter);
                usort($auditLogs, static fn(AuditLog $a, AuditLog $b): int => $a->createdAt <=> $b->createdAt);
            } catch (Throwable) {
                $auditLogs = [];
            }
        }

        // 1. Titelblock & Management Summary
        $this->drawTitleBanner($docTitle, $docSubtitle, $request);
        $this->addVerticalSpace(12);

        $this->drawSectionHeading('1. Steckbrief & Kaufmännische Rahmendaten (Executive Summary)');
        $this->drawKeyValueRow('Vorgangsnummer:', $request->requestNumber, 'Status:', $request->status->label());
        $this->drawKeyValueRow('Anwendung / Lösung:', $request->applicationName, 'Hersteller / Anbieter:', $request->vendorName);
        $this->drawKeyValueRow('Ziel-Version / Edition:', $request->targetVersion ?? 'Standard / Aktuell', 'Betriebsmodell:', $request->deploymentModel->label());
        $this->drawKeyValueRow('Prozess-Blueprint:', $request->blueprintName ?? 'Standard', 'Service-Center:', $request->serviceCenterName ?? 'Zentrale IT');

        $vorhabensArt = $request->replacesRequestNumber !== null
            ? 'Ersatzbeschaffung (' . $request->replacesRequestNumber . ')'
            : 'Neubeschaffung / Erst-Einführung';
        $this->drawKeyValueRow('Vorhabens-Art:', $vorhabensArt, 'Ziel-CI-Typ (CMDB):', ucfirst($request->targetCiType));

        $boDisplay = $request->businessOwnerName ?? '–';
        if ($request->businessOwnerType === 'position' && !empty($request->businessOwnerValue)) {
            $posId = (int) $request->businessOwnerValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $boDisplay = 'Stelle: ' . $this->assigneeLookups['positions'][$posId];
            }
        } elseif ($request->businessOwnerType === 'role' && !empty($request->businessOwnerValue)) {
            $boDisplay = 'Rolle: ' . ($this->assigneeLookups['roles'][$request->businessOwnerValue] ?? $request->businessOwnerValue);
        }

        $faDisplay = $request->functionalAdminName ?? '–';
        if ($request->functionalAdminType === 'position' && !empty($request->functionalAdminValue)) {
            $posId = (int) $request->functionalAdminValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $faDisplay = 'Stelle: ' . $this->assigneeLookups['positions'][$posId];
            }
        } elseif ($request->functionalAdminType === 'role' && !empty($request->functionalAdminValue)) {
            $faDisplay = 'Rolle: ' . ($this->assigneeLookups['roles'][$request->functionalAdminValue] ?? $request->functionalAdminValue);
        }

        $toDisplay = $request->technicalOwnerName ?? '–';
        if ($request->technicalOwnerType === 'position' && !empty($request->technicalOwnerValue)) {
            $posId = (int) $request->technicalOwnerValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $toDisplay = 'Stelle: ' . $this->assigneeLookups['positions'][$posId];
            }
        } elseif ($request->technicalOwnerType === 'role' && !empty($request->technicalOwnerValue)) {
            $toDisplay = 'Rolle: ' . ($this->assigneeLookups['roles'][$request->technicalOwnerValue] ?? $request->technicalOwnerValue);
        }

        $this->drawKeyValueRow('Antragsteller:', $request->requesterName ?? ('User #' . $request->requesterUserId), 'Anwendungsverantwortung:', $boDisplay);
        $this->drawKeyValueRow('Fachl. Administration:', $faDisplay, 'Techn. Administration:', $toDisplay);
        $this->drawKeyValueRow('Kostenstelle:', $request->costCenter ?? '–', 'Bereitstellungsmodell:', $request->deploymentModel->label());

        $submittedStr = $request->submittedAt !== null ? $request->submittedAt->format('d.m.Y H:i') . ' UTC' : 'Noch im Entwurf';
        $completedStr = $request->completedAt !== null ? $request->completedAt->format('d.m.Y H:i') . ' UTC' : ($request->status->allowsTransition() ? 'Freigegeben / Ausstehend' : 'In Bearbeitung');
        $this->drawKeyValueRow('Eingereicht am:', $submittedStr, 'Freigegeben / Abgeschlossen:', $completedStr);

        $oneTimeStr = $request->estimatedOneTimeCost !== null ? number_format($request->estimatedOneTimeCost, 2, ',', '.') . ' ' . $request->currency : '0,00 ' . $request->currency;
        $annualStr  = $request->estimatedAnnualCost !== null ? number_format($request->estimatedAnnualCost, 2, ',', '.') . ' ' . $request->currency : '0,00 ' . $request->currency;
        $tcoStr     = number_format($request->getTotalFirstYearCost(), 2, ',', '.') . ' ' . $request->currency;
        $usersStr   = $request->estimatedUsersCount !== null ? (string) $request->estimatedUsersCount . ' Benutzer / Lizenzen' : 'Nicht beziffert';

        $this->drawKeyValueRow('Einmalkosten (Setup):', $oneTimeStr, 'Laufende Jahreskosten:', $annualStr);
        $this->drawKeyValueRow('Gesamtkosten 1. Jahr (TCO):', $tcoStr, 'Geplanter Nutzerkreis:', $usersStr);

        $threeYearTcoStr = number_format($request->calculateThreeYearTco(), 2, ',', '.') . ' ' . $request->currency;
        $slaInfo = $request->totalSlaPauseMinutes > 0
            ? sprintf('%d Min. pausiert (Netto-SLA aktiv)', $request->totalSlaPauseMinutes)
            : ($request->isSlaPaused() ? 'Aktuell pausiert' : 'Laufend (Keine Unterbrechung)');
        $this->drawKeyValueRow('3-Jahres TCO (F-046):', $threeYearTcoStr, 'Netto-SLA Klärungsstatus:', $slaInfo);
        $this->addVerticalSpace(10);

        // 2. Bedarfsbegründung & Eingangsformular des Antragstellers
        $this->drawSectionHeading('2. Fachliche Bedarfsbegründung & Eingangsangaben');
        $this->drawParagraph('Bezeichnung des Vorhabens: ' . $request->title, true);

        $intakeSchema = $request->blueprintSnapshot['intake_form_schema'] ?? [];
        $govSchema    = $request->blueprintSnapshot['governance_form_schema'] ?? [];
        $allSchemas   = array_merge(is_array($govSchema) ? $govSchema : [], is_array($intakeSchema) ? $intakeSchema : []);
        $schemaLabels = [];
        $intakeOptionsMap = [];
        if ($allSchemas !== []) {
            foreach ($allSchemas as $f) {
                if (isset($f['key'], $f['label'])) {
                    $k = (string) $f['key'];
                    $schemaLabels[$k] = (string) $f['label'];
                    $src = (string) ($f['options_source'] ?? 'custom');
                    if ($src === 'irm_positions') {
                        $intakeOptionsMap[$k] = $this->assigneeLookups['positions'] ?? [];
                    } elseif ($src === 'roles') {
                        $intakeOptionsMap[$k] = $this->assigneeLookups['roles'] ?? [];
                    } elseif ($src === 'users') {
                        $intakeOptionsMap[$k] = $this->assigneeLookups['users'] ?? [];
                    } elseif (isset($f['options']) && is_array($f['options'])) {
                        foreach ($f['options'] as $optK => $optV) {
                            if (is_array($optV)) {
                                $intakeOptionsMap[$k][(string)($optV['value'] ?? $optK)] = (string)($optV['label'] ?? ($optV['value'] ?? $optK));
                            } elseif (is_string($optK) && !is_numeric($optK)) {
                                $intakeOptionsMap[$k][(string)$optK] = (string)$optV;
                            } else {
                                $intakeOptionsMap[$k][(string)$optV] = (string)$optV;
                            }
                        }
                    }
                }
            }
        }

        if ($request->intakeData === []) {
            $this->drawParagraph('Keine zusätzlichen strukturierten Eingangsdaten hinterlegt.', false);
        } else {
            foreach ($request->intakeData as $k => $v) {
                $label = $schemaLabels[$k] ?? (string) $k;
                $valStr = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
                if (isset($intakeOptionsMap[$k][$valStr])) {
                    $valStr = $intakeOptionsMap[$k][$valStr];
                } elseif ($valStr === 'yes') {
                    $valStr = 'Ja';
                } elseif ($valStr === 'no') {
                    $valStr = 'Nein';
                }
                $this->drawFieldBlock($label, $valStr, $request);
            }
        }
        $this->addVerticalSpace(10);

        // 3. Detaillierte Fachprüfungen (Phasen & Prüf-Gates)
        $this->drawSectionHeading('3. Ergebnisse der Fach-, Sicherheits- & Compliance-Prüfungen (Gates)');

        $currentStage = null;
        foreach ($gates as $gate) {
            if ($currentStage !== $gate->stageKey) {
                $currentStage = $gate->stageKey;
                $this->ensureSpace(45, $request);
                $this->drawSubHeading($gate->stageTitle);
            }

            $this->drawGateBlock($gate, $request, $testCasesByGate);
        }
        $this->addVerticalSpace(10);

        // 4. Konsolidierte Betriebsauflagen
        $this->drawSectionHeading('4. Zusammenfassung verbindlicher Betriebsauflagen');
        $conditionsText = $request->compiledConditionsText;
        if ($conditionsText === null || trim($conditionsText) === '') {
            $gateConditions = [];
            foreach ($gates as $g) {
                if ($g->conditionsText !== null && trim($g->conditionsText) !== '') {
                    $gateConditions[] = sprintf('• Auflagen aus Gate „%s“: %s', $g->gateTitle, trim($g->conditionsText));
                }
            }
            if ($gateConditions !== []) {
                $conditionsText = implode("\n\n", $gateConditions);
            }
        }

        if ($conditionsText !== null && trim($conditionsText) !== '') {
            $this->drawHighlightedBox('Verbindliche Auflagen für Einführung & Regelbetrieb:', $conditionsText, $request);
        } else {
            $this->drawParagraph('Es wurden keine einschränkenden Betriebsauflagen durch die Prüfinstanzen festgelegt.', false);
        }
        $this->addVerticalSpace(10);

        // 5. Revisionssichere Freigabe- & Entscheidungstabelle
        $this->drawSectionHeading('5. Revisionssichere Freigabe- & Entscheidungstabelle');
        $votesByGate = [];
        foreach ($votes as $v) {
            $votesByGate[$v->gateInstanceId][] = $v;
        }

        foreach ($gates as $gate) {
            $decider = $gate->decidedByName ?? ($gate->decidedByUserId !== null ? 'User #' . $gate->decidedByUserId : '–');
            if ($gate->onBehalfOfName !== null) {
                $decider .= ' (i. V. für ' . $gate->onBehalfOfName . ')';
            }
            $dateStr = $gate->decidedAt !== null ? $gate->decidedAt->format('d.m.Y H:i') . ' UTC' : 'Ausstehend';
            $aiBadge = $gate->aiAssisted ? ' [KI-gestützt]' : '';
            $quorumBadge = $gate->requiredApprovalsCount > 1 ? sprintf(' [Quorum: %d/%d Stimmen]', $gate->approvalsReceivedCount, $gate->requiredApprovalsCount) : '';
            $adhocBadge = $gate->isAdhoc ? ' [Ad-hoc]' : '';
            $line = sprintf(
                '• [%s] %s | Prüfer: %s | Datum: %s%s%s%s',
                $gate->status->label(),
                $gate->gateTitle,
                $decider,
                $dateStr,
                $quorumBadge,
                $adhocBadge,
                $aiBadge
            );
            $this->drawParagraph($line, false, $request);

            if (isset($votesByGate[$gate->id])) {
                foreach ($votesByGate[$gate->id] as $v) {
                    $voter = $v->voterName ?? ('User #' . $v->userId);
                    if ($v->onBehalfOfName !== null) {
                        $voter .= ' (i. V. für ' . $v->onBehalfOfName . ')';
                    }
                    $vLine = sprintf('   - Stimme: [%s] von %s am %s UTC%s', $v->voteStatus->label(), $voter, $v->createdAt->format('d.m.Y H:i'), $v->conditionsText ? ' (Auflagen: ' . $v->conditionsText . ')' : '');
                    $this->drawParagraph($vLine, false, $request);
                }
            }
        }
        $this->addVerticalSpace(10);

        // 6. Test- & Qualitätssicherungs-Protokoll (Technisch & Fachlich)
        $this->ensureSpace(50, $request);
        $this->drawSectionHeading('6. Test- & Qualitätssicherungs-Protokoll (Technisch & Fachlich)');
        if ($testCases !== []) {
            $gateTitles = [];
            foreach ($gates as $g) {
                $gateTitles[$g->id] = $g->gateTitle;
            }

            $tcTotal    = count($testCases);
            $tcPassed   = 0;
            $tcWithCond = 0;
            $tcFailed   = 0;
            $tcPending  = 0;
            foreach ($testCases as $tc) {
                match ($tc->testStatus) {
                    ProcurementTestStatus::PASSED                 => $tcPassed++,
                    ProcurementTestStatus::PASSED_WITH_CONDITIONS => $tcWithCond++,
                    ProcurementTestStatus::FAILED                 => $tcFailed++,
                    ProcurementTestStatus::PENDING                => $tcPending++,
                };
            }

            $summaryStats = sprintf(
                'Gesamt: %d Testfälle | Bestanden: %d | Mit Auflagen: %d | Fehlgeschlagen: %d | Ausstehend: %d',
                $tcTotal,
                $tcPassed,
                $tcWithCond,
                $tcFailed,
                $tcPending
            );
            $this->drawParagraph($summaryStats, true, $request);

            $qaStatus = ($tcFailed === 0 && $tcTotal > 0 && $tcPending === 0)
                ? 'Freigabefähig: Alle Testfälle erfolgreich abgeschlossen.'
                : ($tcFailed > 0
                    ? sprintf('Freigabeschnittstelle gesperrt: %d Testfall/Testfälle fehlgeschlagen.', $tcFailed)
                    : ($tcPending > 0 ? sprintf('In Durchführung: Noch %d Testfall/Testfälle ausstehend.', $tcPending) : 'Keine Tests definiert.'));
            $this->drawParagraph('Qualitätsstatus: ' . $qaStatus, false, $request);
            $this->addVerticalSpace(6);

            $this->drawParagraph('Detaillierte Testmatrix und Prüfbefunde:', true, $request);
            $this->addVerticalSpace(4);

            foreach ($testCases as $tc) {
                $this->ensureSpace(40, $request);
                $gTitle = $gateTitles[$tc->gateInstanceId] ?? ('Gate #' . $tc->gateInstanceId);
                $execInfo = $tc->executedByName !== null ? (' durch ' . $tc->executedByName) : ($tc->executedByUserId ? ' durch User #' . $tc->executedByUserId : '');
                $execDate = $tc->executedAt !== null ? (' am ' . $tc->executedAt->format('d.m.Y H:i') . ' UTC') : '';
                $statusTag = '[' . $tc->testStatus->label() . ']';

                $header = sprintf('• %s %s (%s)%s', $statusTag, $tc->testCaseTitle, $gTitle, $execInfo . $execDate);
                $this->drawParagraph($header, true, $request);

                if ($tc->createdByName !== null && $tc->createdByName !== $tc->executedByName) {
                    $crDate = $tc->createdAt->format('d.m.Y H:i') . ' UTC';
                    $this->drawParagraph(sprintf('   Erfasst von: %s am %s', $tc->createdByName, $crDate), false, $request);
                }

                if ($tc->expectedBehavior !== null && trim($tc->expectedBehavior) !== '') {
                    $this->drawParagraph('   Soll-Verhalten (Erwartung): ' . trim($tc->expectedBehavior), false, $request);
                }

                if ($tc->actualResult !== null && trim($tc->actualResult) !== '') {
                    $this->drawParagraph('   Ist-Ergebnis (Befund): ' . trim($tc->actualResult), false, $request);
                } elseif ($tc->testStatus === ProcurementTestStatus::PENDING) {
                    $this->drawParagraph('   Ist-Ergebnis: Testausführung im zugewiesenen Prüf-Gate ausstehend.', false, $request);
                }

                if (!empty($tc->screenshots)) {
                    $scList = [];
                    foreach ($tc->screenshots as $sc) {
                        $scList[] = sprintf('%s (%s KB, SHA-256: %s...)', $sc->originalFilename, number_format($sc->fileSizeBytes / 1024, 1, ',', '.'), substr($sc->sha256Hash, 0, 16));
                    }
                    $this->drawParagraph('   Bildnachweise: ' . implode('; ', $scList), false, $request);
                }
                $this->addVerticalSpace(4);
            }
            $this->addVerticalSpace(8);
        } elseif ($plannedTestCases !== []) {
            $this->drawParagraph(sprintf('Vordefinierte Qualitätssicherungs-Testmatrix gemäß Prozess-Blueprint (%d Testfälle vorbefüllt):', count($plannedTestCases)), true, $request);
            $this->drawParagraph('Status: Durchführung und formale Abnahme im zuständigen Prüf-Gate ausstehend.', false, $request);
            $this->addVerticalSpace(6);

            foreach ($plannedTestCases as $ptc) {
                $this->ensureSpace(30, $request);
                $header = sprintf('• [Vorbefüllt / Ausstehend] %s (%s)', $ptc['title'], $ptc['gate_title']);
                $this->drawParagraph($header, true, $request);
                if ($ptc['expected'] !== '') {
                    $this->drawParagraph('   Soll-Verhalten (Erwartung): ' . $ptc['expected'], false, $request);
                }
                $this->drawParagraph('   Ist-Ergebnis: Durchführung im Rahmen der Phasenprüfung ausstehend.', false, $request);
                $this->addVerticalSpace(4);
            }
            $this->addVerticalSpace(8);
        } else {
            $this->drawParagraph('Für diese Beschaffung wurden weder im Blueprint noch im Freigabelauf gesonderte Qualitätssicherungstests protokolliert.', false, $request);
            $this->addVerticalSpace(8);
        }

        // 7. Dokumentierte Rückfragen & Netto-SLA-Klärungsschleifen
        $this->drawSectionHeading('7. Dokumentierte Rückfragen & Netto-SLA-Klärungsschleifen');
        if ($clarifications !== []) {
            foreach ($clarifications as $c) {
                $qAuthor   = $c->requestedByName ?? ('User #' . $c->requestedByUserId);
                $qDate     = $c->createdAt->format('d.m.Y H:i') . ' UTC';
                $gateLabel = $c->gateTitle ?? ('Gate #' . $c->gateInstanceId);
                $this->drawParagraph(sprintf('• Rückfrage zu %s (%s):', $gateLabel, $qDate), true, $request);
                $this->drawParagraph('  Frage: ' . $c->question, false, $request);
                if ($c->isAnswered()) {
                    $aAuthor = $c->answeredByName ?? ($c->answeredByUserId ? 'User #' . $c->answeredByUserId : '–');
                    $aDate   = $c->answeredAt !== null ? $c->answeredAt->format('d.m.Y H:i') . ' UTC' : '';
                    $this->drawParagraph(sprintf('  Antwort von %s (%s): %s', $aAuthor, $aDate, (string) $c->answer), false, $request);
                } else {
                    $this->drawParagraph('  Status: Offen (Netto-SLA pausiert)', false, $request);
                }
                $this->addVerticalSpace(4);
            }
            $this->addVerticalSpace(8);
        } else {
            $this->drawParagraph('Keine Klärungsschleifen erforderlich – reibungslose Prüfung ohne Rückfragen.', false, $request);
            $this->addVerticalSpace(8);
        }

        // 8. Verknüpfte Betriebs-Artefakte (Transition) & Anlagenverzeichnis
        $this->drawSectionHeading('8. Verknüpfte Betriebs-Artefakte (Transition) & Anlagenverzeichnis');
        $this->drawKeyValueRow(
            'CMDB Configuration Item:',
            $request->linkedCmdbCiId !== null ? 'CI-ID #' . $request->linkedCmdbCiId : 'Noch nicht überführt',
            'SAM-Vertrag (F-035):',
            $request->linkedContractId !== null ? 'Vertrag-ID #' . $request->linkedContractId : 'Noch nicht angelegt'
        );
        $this->drawKeyValueRow(
            'SAM-Lizenzpool (F-035):',
            $request->linkedLicenseId !== null ? 'Lizenzpool-ID #' . $request->linkedLicenseId : 'Noch nicht angelegt',
            'Rollout-Change (F-018):',
            $request->linkedChangeTicketId !== null ? 'Ticket-ID #' . $request->linkedChangeTicketId : 'Noch nicht angelegt'
        );
        $this->addVerticalSpace(6);

        if ($attachments === []) {
            $this->drawParagraph('Keine Herstellerunterlagen oder Nachweisdokumente beigefügt.', false, $request);
        } else {
            $this->drawParagraph('Verzeichnis geprüfter Herstellerdokumente (Produktblätter, TOMs, AVV, Zertifikate, Angebote):', true, $request);
            foreach ($attachments as $att) {
                $aiNote = $att->extractionStatus === 'completed' ? ' [KI-Volltext extrahiert]' : '';
                $attLine = sprintf(
                    '• [%s] %s (%s KB)%s – SHA-256: %s',
                    $att->documentCategory->label(),
                    $att->originalFilename,
                    number_format($att->fileSizeBytes / 1024, 1, ',', '.'),
                    $aiNote,
                    substr($att->sha256Hash, 0, 32) . '...'
                );
                $this->drawParagraph($attLine, false, $request);
            }
        }
        $this->addVerticalSpace(10);

        // 9. Chronologie & Audit-Trail der Statuswechsel
        $this->drawAuditLogSection($auditLogs, $request);

        // Kryptografisches Integritätssiegel
        $sealPayload = $request->requestNumber . '|' . $request->applicationName . '|' . $request->status->value . '|' . count($gates);
        $sealHash = hash('sha256', $sealPayload);
        $this->ensureSpace(35, $request);
        $this->addVerticalSpace(8);
        $this->drawParagraph('Kryptografischer Dossier-Prüfwert (SHA-256): ' . $sealHash, false, $request);
        $this->drawParagraph('Erzeugt am: ' . $this->clock->now()->format('d.m.Y H:i:s') . ' UTC durch ServiceAnker IT-Governance Engine.', false, $request);

        // Letzte Seite abschließen
        $this->finishCurrentPage();

        return $this->compilePdfDocument($docTitle, $request->requestNumber);
    }

    private function startNewPage(AppProcurementRequest $request): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';
        $this->cursorY = 785.0;

        // Kopfzeile auf jeder Seite
        $isDraft = !$request->status->allowsTransition();
        $headerRight = $request->requestNumber . ($isDraft ? ' [ENTWURF / IN PRÜFUNG]' : ' [FREIGEGEBENES DOSSIER]');

        $this->currentStream .= "0.93 0.95 0.98 rg 40 795 515 22 re f\n";
        $this->drawTextAt(48, 803, 'ServiceAnker – Anwendungsbeschaffung & Software-Onboarding', 8, true, '0.10 0.20 0.35');
        $this->drawTextAt(360, 803, $headerRight, 8, true, '0.10 0.20 0.35');
        $this->currentStream .= "0.75 0.80 0.86 RG 0.7 w 40 795 m 555 795 l S\n";
        $this->currentStream .= "0.07 0.09 0.14 rg\n";
        $this->cursorY = 772.0;
    }

    private function finishCurrentPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }
    }

    private function ensureSpace(float $neededPoints, AppProcurementRequest $request): void
    {
        if ($this->cursorY - $neededPoints < 60.0) {
            $this->startNewPage($request);
        }
    }

    private function addVerticalSpace(float $pts): void
    {
        $this->cursorY -= $pts;
    }

    private function drawTitleBanner(string $title, string $subtitle, AppProcurementRequest $request): void
    {
        $this->currentStream .= "0.11 0.23 0.37 rg 40 " . sprintf('%.1f', $this->cursorY - 46) . " 515 48 re f\n";
        $this->drawTextAt(50, $this->cursorY - 18, $title, 12, true, '1 1 1');
        $this->drawTextAt(50, $this->cursorY - 34, $subtitle . ' | Akte: ' . $request->requestNumber, 8.5, false, '0.92 0.96 1.0');
        $this->currentStream .= "0.07 0.09 0.14 rg\n";
        $this->cursorY -= 54.0;
    }

    private function drawSectionHeading(string $heading): void
    {
        if ($this->cursorY < 95.0) {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
            $this->cursorY = 772.0;
        }
        $this->currentStream .= "0.88 0.92 0.97 rg 40 " . sprintf('%.1f', $this->cursorY - 16) . " 515 18 re f\n";
        $this->drawTextAt(46, $this->cursorY - 11, $heading, 10, true, '0.06 0.18 0.34');
        $this->currentStream .= "0.07 0.09 0.14 rg\n";
        $this->cursorY -= 24.0;
    }

    private function drawSubHeading(string $subHeading): void
    {
        $this->drawTextAt(44, $this->cursorY - 10, $subHeading, 9.5, true, '0.08 0.22 0.40');
        $this->cursorY -= 16.0;
    }

    private function drawKeyValueRow(string $label1, string $val1, string $label2, string $val2): void
    {
        $this->drawTextAt(46, $this->cursorY - 10, $label1, 8.5, true, '0.18 0.22 0.28');
        $this->drawTextAt(165, $this->cursorY - 10, $this->truncate($val1, 38), 8.5, false, '0.05 0.07 0.10');

        $this->drawTextAt(310, $this->cursorY - 10, $label2, 8.5, true, '0.18 0.22 0.28');
        $this->drawTextAt(425, $this->cursorY - 10, $this->truncate($val2, 34), 8.5, false, '0.05 0.07 0.10');

        $this->currentStream .= "0.85 0.88 0.92 RG 0.4 w 44 " . sprintf('%.1f', $this->cursorY - 14) . " m 550 " . sprintf('%.1f', $this->cursorY - 14) . " l S\n";
        $this->cursorY -= 15.0;
    }

    private function drawFieldBlock(string $label, string $value, AppProcurementRequest $request): void
    {
        $lines = $this->wrapText($value, 88);
        $needed = 14.0 + (count($lines) * 11.0);
        $this->ensureSpace($needed, $request);

        $this->drawTextAt(46, $this->cursorY - 9, $label . ':', 8.5, true, '0.12 0.18 0.26');
        $this->cursorY -= 12.0;
        foreach ($lines as $line) {
            $this->drawTextAt(54, $this->cursorY - 9, $line, 8.5, false, '0.05 0.07 0.10');
            $this->cursorY -= 11.0;
        }
        $this->cursorY -= 3.0;
    }

    /**
     * @param array<int, list<AppProcurementTestCase>> $testCasesByGate
     */
    private function drawGateBlock(AppProcurementGateInstance $gate, AppProcurementRequest $request, array $testCasesByGate = []): void
    {
        $this->ensureSpace(65.0, $request);

        // Gate Header Box mit klarem Kontrast (hellblaues Feld, tiefdunkle Schrift)
        $this->currentStream .= "0.90 0.94 0.98 rg 0.72 0.80 0.90 RG 0.5 w 46 " . sprintf('%.1f', $this->cursorY - 16) . " 504 16 re B\n";
        $this->drawTextAt(50, $this->cursorY - 11, 'Gate: ' . $gate->gateTitle . ' [' . $gate->status->label() . ']', 9, true, '0.06 0.16 0.30');
        $assigneeLabel = 'Zuständig: ' . $this->formatAssigneeLabel($gate);
        $this->drawTextAt(355, $this->cursorY - 11, $this->truncate($assigneeLabel, 40), 8, true, '0.14 0.22 0.34');
        $this->cursorY -= 20.0;

        // Prüfer und Entscheidungszeitpunkt (falls bereits entschieden)
        if ($gate->decidedAt !== null || $gate->decidedByName !== null || $gate->decidedByUserId !== null) {
            $decider = $gate->decidedByName ?? ($gate->decidedByUserId ? 'User #' . $gate->decidedByUserId : '–');
            if ($gate->onBehalfOfName !== null) {
                $decider .= ' (i. V. für ' . $gate->onBehalfOfName . ')';
            }
            $decDate = $gate->decidedAt !== null ? $gate->decidedAt->format('d.m.Y H:i') . ' UTC' : 'Datum offen';
            $decLine = sprintf('• Prüfentscheidung: [%s] dokumentiert von %s am %s', $gate->status->label(), $decider, $decDate);
            $this->ensureSpace(13.0, $request);
            $this->drawTextAt(54, $this->cursorY - 9, $decLine, 8.4, true, '0.06 0.16 0.30');
            $this->cursorY -= 11.5;
        }

        // Test- & Qualitätssicherungs-Kurzstatus für dieses Gate
        if (isset($testCasesByGate[$gate->id]) && $testCasesByGate[$gate->id] !== []) {
            $gateTcs = $testCasesByGate[$gate->id];
            $tcTotal = count($gateTcs);
            $tcPassed = 0;
            $tcWithCond = 0;
            $tcFailed = 0;
            $tcPending = 0;
            foreach ($gateTcs as $gtc) {
                match ($gtc->testStatus) {
                    ProcurementTestStatus::PASSED => $tcPassed++,
                    ProcurementTestStatus::PASSED_WITH_CONDITIONS => $tcWithCond++,
                    ProcurementTestStatus::FAILED => $tcFailed++,
                    ProcurementTestStatus::PENDING => $tcPending++,
                };
            }
            $tcSummary = sprintf(
                '• Qualitätssicherung (F-047): %d Testfälle (%d bestanden, %d mit Auflagen, %d fehlgeschlagen, %d ausstehend) – Vollständiges Protokoll siehe Kapitel 6.',
                $tcTotal,
                $tcPassed,
                $tcWithCond,
                $tcFailed,
                $tcPending
            );
            $this->ensureSpace(13.0, $request);
            $this->drawTextAt(54, $this->cursorY - 9, $tcSummary, 8.4, true, '0.08 0.22 0.40');
            $this->cursorY -= 11.5;
        }

        // Schema-Labels & Options-Map aufbauen (unterstützt assoziative Maps und Listen aus {value, label})
        $fieldLabels = [];
        $fieldOptions = [];
        foreach ($gate->formSchema as $f) {
            if (isset($f['key'], $f['label'])) {
                $k = (string) $f['key'];
                $fieldLabels[$k] = (string) $f['label'];
                if (isset($f['options']) && is_array($f['options'])) {
                    $optMap = [];
                    foreach ($f['options'] as $optKey => $optVal) {
                        if (is_array($optVal) && isset($optVal['value'])) {
                            $optMap[(string) $optVal['value']] = (string) ($optVal['label'] ?? $optVal['value']);
                        } elseif (is_scalar($optVal)) {
                            $optMap[(string) $optKey] = (string) $optVal;
                        }
                    }
                    $fieldOptions[$k] = $optMap;
                }
            }
        }

        if ($gate->formData !== []) {
            foreach ($gate->formData as $fKey => $fVal) {
                $lbl = $fieldLabels[$fKey] ?? (string) $fKey;
                $rawStr = is_scalar($fVal) ? (string) $fVal : (string) json_encode($fVal, JSON_UNESCAPED_UNICODE);
                if (isset($fieldOptions[$fKey][$rawStr])) {
                    $rawStr = $fieldOptions[$fKey][$rawStr];
                } elseif ($rawStr === 'yes' || $rawStr === 'true' || $rawStr === '1') {
                    $rawStr = 'Ja';
                } elseif ($rawStr === 'no' || $rawStr === 'false' || $rawStr === '0') {
                    $rawStr = 'Nein';
                }

                $itemLines = $this->wrapText('• ' . $lbl . ': ' . $rawStr, 90);
                foreach ($itemLines as $lIdx => $itemLine) {
                    $this->ensureSpace(13.0, $request);
                    $xPos = $lIdx === 0 ? 54.0 : 62.0;
                    $this->drawTextAt($xPos, $this->cursorY - 9, $itemLine, 8.4, false, '0.05 0.07 0.10');
                    $this->cursorY -= 11.5;
                }
            }
        } elseif ($gate->status->value === 'skipped_by_condition') {
            $this->ensureSpace(13.0, $request);
            $this->drawTextAt(54, $this->cursorY - 9, '• Automatisch übersprungen (Bedingung gemäß Antragsdaten nicht einschlägig).', 8.2, false, '0.25 0.30 0.38');
            $this->cursorY -= 11.5;
        }

        if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
            $this->drawHighlightedBox('Auflagen aus Gate „' . $gate->gateTitle . '“:', $gate->conditionsText, $request);
        }

        if ($gate->decisionComment !== null && trim($gate->decisionComment) !== '' && $gate->status->value !== 'skipped_by_condition') {
            $this->drawParagraph('Prüfer-Vermerk: ' . $gate->decisionComment, false, $request);
        }

        $this->cursorY -= 6.0;
    }

    private function resolveAssigneeLookups(): void
    {
        if ($this->pdo === null) {
            return;
        }

        try {
            if (empty($this->assigneeLookups['service_centers'])) {
                $stmt = $this->pdo->query("SELECT `id`, `name` FROM `service_centers`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $this->assigneeLookups['service_centers'][(int) $row['id']] = (string) $row['name'];
                    }
                }
            }
            if (empty($this->assigneeLookups['positions'])) {
                $stmt = $this->pdo->query("SELECT `id`, `name`, `code`, `department` FROM `irm_positions`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $code = trim((string) ($row['code'] ?? ''));
                        $dept = trim((string) ($row['department'] ?? ''));
                        $suffix = '';
                        if ($code !== '') {
                            $suffix = ' (' . $code . ($dept !== '' ? ' – ' . $dept : '') . ')';
                        } elseif ($dept !== '') {
                            $suffix = ' (' . $dept . ')';
                        }
                        $this->assigneeLookups['positions'][(int) $row['id']] = ((string) $row['name']) . $suffix;
                    }
                }
            }
            if (empty($this->assigneeLookups['roles'])) {
                $stmt = $this->pdo->query("SELECT `slug`, `name` FROM `roles`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $this->assigneeLookups['roles'][(string) $row['slug']] = (string) $row['name'];
                    }
                }
            }
            if (empty($this->assigneeLookups['users'])) {
                $stmt = $this->pdo->query("SELECT `id`, `first_name`, `last_name` FROM `users`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $fn = trim((string) ($row['first_name'] ?? ''));
                        $ln = trim((string) ($row['last_name'] ?? ''));
                        $name = trim($fn . ' ' . $ln);
                        $this->assigneeLookups['users'][(int) $row['id']] = $name !== '' ? $name : ('User #' . $row['id']);
                    }
                }
            }
        } catch (Throwable) {
            // Silently ignore DB errors on lookups fallback
        }
    }

    private function drawHighlightedBox(string $title, string $body, AppProcurementRequest $request): void
    {
        $lines = $this->wrapText($body, 86);
        $boxHeight = 18.0 + (count($lines) * 11.0);
        $this->ensureSpace($boxHeight + 8.0, $request);

        $this->currentStream .= "0.99 0.96 0.88 rg 0.82 0.58 0.12 RG 0.8 w 48 " . sprintf('%.1f', $this->cursorY - $boxHeight) . " 500 " . sprintf('%.1f', $boxHeight) . " re B\n";
        $this->drawTextAt(54, $this->cursorY - 12, $title, 8.5, true, '0.45 0.24 0.02');
        $this->cursorY -= 16.0;

        foreach ($lines as $line) {
            $this->drawTextAt(56, $this->cursorY - 9, $line, 8.3, false, '0.08 0.08 0.08');
            $this->cursorY -= 11.0;
        }
        $this->currentStream .= "0.07 0.09 0.14 rg\n";
        $this->cursorY -= 8.0;
    }

    private function formatAssigneeLabel(AppProcurementGateInstance $gate): string
    {
        $type = $gate->assigneeType;
        $val  = $gate->assigneeValue;

        if ($type === 'role') {
            $roleName = $this->assigneeLookups['roles'][$val] ?? match ($val) {
                'requester'     => 'Melder',
                'agent'         => 'Bearbeiter',
                'teamlead'      => 'Teamleitung',
                'approver'      => 'Genehmiger',
                'revisor'       => 'Prüfer',
                'asset_manager' => 'Inventarverwaltung',
                'admin'         => 'Administrator',
                'isb'           => 'Informationssicherheitsbeauftragter (ISB)',
                'dsb'           => 'Datenschutzbeauftragter (DSB)',
                default         => ucfirst($val),
            };
            return 'Rolle: ' . $roleName;
        }

        if ($type === 'service_center') {
            $name = $this->assigneeLookups['service_centers'][(int) $val] ?? null;
            return 'Service-Center: ' . ($name ?? ('#' . $val));
        }

        if ($type === 'position') {
            $title = $this->assigneeLookups['positions'][(int) $val] ?? null;
            return 'Stelle: ' . ($title ?? ('#' . $val));
        }

        if ($type === 'user') {
            $name = $this->assigneeLookups['users'][(int) $val] ?? null;
            return 'Benutzer: ' . ($name ?? ('#' . $val));
        }

        if ($type === 'requester') {
            $name = $this->assigneeLookups['users'][(int) $val] ?? null;
            return 'Antragsteller' . ($name ? ': ' . $name : '');
        }

        if ($type === 'business_owner') {
            return 'Fachverantwortlicher';
        }

        if ($type === 'technical_owner') {
            return 'Technischer Betreuer';
        }

        return ucfirst($type) . ': ' . $val;
    }

    private function drawParagraph(string $text, bool $bold = false, ?AppProcurementRequest $request = null): void
    {
        $lines = $this->wrapText($text, 92);
        foreach ($lines as $line) {
            if ($request !== null) {
                $this->ensureSpace(13.0, $request);
            }
            $this->drawTextAt(46, $this->cursorY - 9, $line, 8.5, $bold, '0.05 0.07 0.10');
            $this->cursorY -= 11.5;
        }
    }

    /**
     * @param list<string> $roles
     */
    private function drawSignatureLines(array $roles): void
    {
        $this->cursorY -= 26.0;
        $colWidth = 165.0;
        $startX = 48.0;

        foreach (array_slice($roles, 0, 3) as $idx => $roleLabel) {
            $x = $startX + ($idx * $colWidth);
            $this->currentStream .= "0.35 0.40 0.48 RG 0.7 w " . sprintf('%.1f %.1f m %.1f %.1f l S', $x, $this->cursorY, $x + 145.0, $this->cursorY) . "\n";
            $this->drawTextAt($x, $this->cursorY - 11, $this->truncate($roleLabel, 30), 8, true, '0.07 0.09 0.14');
            $this->drawTextAt($x, $this->cursorY - 21, 'Datum / Unterschrift / Freigabe', 7.5, false, '0.22 0.26 0.32');
        }
        $this->cursorY -= 32.0;
    }

    private function drawTextAt(
        float $x,
        float $y,
        string $text,
        float $fontSize = 9.0,
        bool $bold = false,
        string $rgbColor = '0.07 0.09 0.14'
    ): void {
        $fontRef = $bold ? '/F2' : '/F1';
        $encoded = $this->encodePdfText($text);
        $this->currentStream .= sprintf("BT %s rg %s %.1f Tf %.1f %.1f Td (%s) Tj ET\n", $rgbColor, $fontRef, $fontSize, $x, $y, $encoded);
    }

    private function encodePdfText(string $text): string
    {
        // Konvertiere UTF-8 nach Windows-1252 (WinAnsiEncoding für PDF Standard-Fonts Helvetica)
        $converted = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) : false;
        if ($converted === false) {
            $converted = $text;
        }
        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', ' ', ' '],
            (string) $converted
        );
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, int $maxChars): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return ['–'];
        }
        $paragraphs = explode("\n", $text);
        $lines = [];
        foreach ($paragraphs as $p) {
            $wrapped = wordwrap(trim($p), $maxChars, "\n", true);
            foreach (explode("\n", $wrapped) as $wLine) {
                $lines[] = $wLine;
            }
        }
        return $lines;
    }

    private function truncate(string $text, int $maxLen): string
    {
        $text = trim(str_replace(["\r", "\n"], ' ', $text));
        if (strlen($text) <= $maxLen) {
            return $text;
        }
        return substr($text, 0, $maxLen - 1) . '...';
    }

    /**
     * @param list<AuditLog> $auditLogs
     */
    private function drawAuditLogSection(array $auditLogs, AppProcurementRequest $request): void
    {
        $this->ensureSpace(50, $request);
        $this->drawSectionHeading('9. Chronologie & Audit-Trail der Statuswechsel');

        if ($auditLogs === []) {
            $this->drawParagraph('Keine gesonderten Status-Audit-Einträge erfasst.', false, $request);
            $this->addVerticalSpace(8);
            return;
        }

        foreach ($auditLogs as $log) {
            $this->ensureSpace(14.0, $request);
            $dtStr = $log->createdAt->setTimezone($this->utc)->format('d.m.Y H:i') . ' UTC';
            $actor = $log->actorFullName ?: ($log->actorUsername ?: ($log->actorUserId ? 'User #' . $log->actorUserId : 'System'));

            $desc = $this->formatAuditActionDescription($log);
            $line = sprintf('• [%s] %s | Akteur: %s', $dtStr, $desc, $actor);
            $this->drawParagraph($line, false, $request);
        }
        $this->addVerticalSpace(8);
    }

    private function formatAuditActionDescription(AuditLog $log): string
    {
        $action    = $log->action;
        $oldStatus = $log->oldValues['status'] ?? null;
        $newStatus = $log->newValues['status'] ?? null;

        if ($oldStatus !== null && $newStatus !== null && $oldStatus !== $newStatus) {
            return sprintf('Statuswechsel: %s -> %s', (string) $oldStatus, (string) $newStatus);
        }

        return match ($action) {
            'procurement.submitted'              => 'Antrag eingereicht' . ($newStatus ? ' [Status: ' . $newStatus . ']' : ''),
            'procurement.transition.executed'     => '1-Klick Go-Live Transition ausgeführt [Status: completed]',
            'procurement.gate.decided'            => 'Gate-Prüfentscheidung dokumentiert',
            'procurement.reopened'                => 'Vorgang zur Nachbesserung wiedereröffnet',
            'procurement.clarification.requested' => 'Klärungsschleife / Rückfrage eingeleitet (Netto-SLA pausiert)',
            'procurement.clarification.answered'  => 'Rückfrage beantwortet (Netto-SLA fortgesetzt)',
            'procurement.adhoc_gate.added'        => 'Zusätzliches Ad-hoc-Gate ergänzt',
            'procurement.test_case.created'       => 'QS-Testfall dokumentiert',
            'procurement.test_case.executed'      => 'QS-Testergebnis protokolliert',
            default                               => 'Ereignis: ' . $action,
        };
    }

    private function compilePdfDocument(string $title, string $requestNumber): string
    {
        $totalPages = max(1, count($this->pages));
        $objects = [];

        // Obj 1: Catalog, Obj 2: Pages, Obj 3: Font Regular, Obj 4: Font Bold
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $kidsRefs = [];
        $nextObjId = 5;

        foreach ($this->pages as $idx => $pageContent) {
            $pageNum = $idx + 1;
            // Fußzeile mit Seitennummer anhängen
            $footerStream = "0.75 0.80 0.86 RG 0.5 w 40 42 m 555 42 l S\n";
            $footerStream .= "0.35 0.35 0.35 rg\n";
            $footerLeftRaw = str_replace('{request_number}', $requestNumber, $this->currentFooterTemplate);
            $footerLeft = $this->encodePdfText($this->truncate($footerLeftRaw, 72));
            $footerRight = $this->encodePdfText("Seite {$pageNum} von {$totalPages}");
            $footerStream .= sprintf("BT /F1 8.0 Tf 46.0 30.0 Td (%s) Tj ET\n", $footerLeft);
            $footerStream .= sprintf("BT /F2 8.0 Tf 490.0 30.0 Td (%s) Tj ET\n", $footerRight);

            $fullStream = $pageContent . $footerStream;
            $contentObjId = $nextObjId++;
            $pageObjId    = $nextObjId++;

            $objects[$contentObjId] = "<< /Length " . strlen($fullStream) . " >>\nstream\n" . $fullStream . "endstream";
            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentObjId} 0 R >>";
            $kidsRefs[] = "{$pageObjId} 0 R";
        }

        $objects[2] = "<< /Type /Pages /Kids [ " . implode(' ', $kidsRefs) . " ] /Count {$totalPages} >>";

        $infoObjId = $nextObjId++;
        $encodedTitle = $this->encodePdfText($title . ' - ' . $requestNumber);
        $objects[$infoObjId] = "<< /Title ({$encodedTitle}) /Creator (ServiceAnker IT-Governance) /Producer (ServiceAnker Native PDF Engine) >>";

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $off = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }

        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R /Info {$infoObjId} 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
