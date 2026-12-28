<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\EmailDirection;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ProcurementTestStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementEmail;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementTestCase;
use App\Models\AuditLog;
use App\Repositories\AuditLogRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Zero-Dependency Native PDF Generator (ISO 32000-1 PDF 1.4) für das
 * ausführliche Anwendungsbeschaffungs-, Compliance- & Freigabedossier (F-046 / F-052).
 *
 * Gestaltet nach den verbindlichen Design-Tokens, Farbpaletten, Typografie- und
 * Komponenten-Standards aus docs/gui_guidelines.md inklusive vollständigem,
 * mehrzeiligem Zeilenumbruch für beliebig lange Eingabewerte.
 */
class AppProcurementPdfService
{
    public const DEFAULT_TITLE    = 'Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung';
    public const DEFAULT_SUBTITLE = 'Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) & DSGVO';
    public const DEFAULT_FOOTER   = 'ServiceAnker Compliance-Dossier | Vorgang: {request_number}';

    // Design-Tokens aus docs/gui_guidelines.md (Kap. 2.1) als PDF-RGB-Strings
    private const COLOR_BG_SIDEBAR   = '0.06 0.09 0.16'; // #0f172a (--bg-sidebar)
    private const COLOR_BG_BODY      = '0.95 0.96 0.98'; // #f1f5f9 (--bg-body)
    private const COLOR_BG_SUBTLE    = '0.97 0.98 0.99'; // #f8fafc (Zebra-Row / Subbox)
    private const COLOR_BG_SURFACE   = '1.00 1.00 1.00'; // #ffffff (--bg-surface)
    private const COLOR_BORDER       = '0.89 0.91 0.94'; // #e2e8f0 (--border-color)
    private const COLOR_BORDER_DARK  = '0.79 0.84 0.89'; // #cbd5e1 (Stärkere Konturlinie)

    private const COLOR_TEXT_MAIN    = '0.06 0.09 0.16'; // #0f172a (--text-main)
    private const COLOR_TEXT_MUTED   = '0.39 0.45 0.55'; // #64748b (--text-muted)
    private const COLOR_WHITE        = '1.00 1.00 1.00'; // #ffffff

    private const COLOR_PRIMARY      = '0.15 0.39 0.92'; // #2563eb (--primary)
    private const COLOR_PRIMARY_DARK = '0.11 0.31 0.85'; // #1d4ed8 (--primary-hover)
    private const COLOR_PRIMARY_SOFT = '0.93 0.96 1.00'; // #eff6ff (Info/Primary Badge BG)

    private const COLOR_SUCCESS      = '0.09 0.64 0.29'; // #16a34a (--success)
    private const COLOR_SUCCESS_DARK = '0.08 0.45 0.21'; // #15803d
    private const COLOR_SUCCESS_SOFT = '0.86 0.98 0.90'; // #dcfce7

    private const COLOR_WARNING      = '0.85 0.47 0.02'; // #d97706 (--warning)
    private const COLOR_WARNING_DARK = '0.57 0.25 0.05'; // #92400e
    private const COLOR_WARNING_SOFT = '0.99 0.95 0.78'; // #fef3c7

    private const COLOR_DANGER       = '0.86 0.15 0.15'; // #dc2626 (--danger)
    private const COLOR_DANGER_DARK  = '0.60 0.11 0.11'; // #991b1b
    private const COLOR_DANGER_SOFT  = '0.99 0.89 0.89'; // #fee2e2

    private const COLOR_REVISOR      = '0.49 0.23 0.93'; // #7c3aed (--revisor)
    private const COLOR_REVISOR_SOFT = '0.95 0.91 1.00'; // #f3e8ff

    // Geometrie des A4-Satzspiegels (595.28 x 841.89 pt)
    private const PAGE_LEFT          = 40.0;
    private const PAGE_RIGHT         = 555.0;
    private const CONTENT_WIDTH      = 515.0;
    private const PAGE_BOTTOM_LIMIT  = 58.0;

    private ClockInterface $clock;
    private ?PDO $pdo = null;
    private ?AuditLogRepository $auditLogRepository = null;
    private DateTimeZone $utc;
    private string $currentFooterTemplate = self::DEFAULT_FOOTER;
    private ?AppProcurementRequest $activeRequest = null;
    private int $kvRowIndex = 0;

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

    // =========================================================================
    // 1. Dossier-Konfiguration & Systemeinstellungen
    // =========================================================================

    /**
     * Ermittelt die zentralen PDF-Dossier-Vorgaben aus den Systemeinstellungen.
     *
     * @return array{document_title: string, document_subtitle: string, footer_text: string}
     */
    public function getPdfSettings(?string $locale = null): array
    {
        $brandName = BrandingService::resolveCurrentAppName();
        $defaultFooter = Translator::trans('pdf.procurement.default_footer', [], $locale);
        if ($brandName !== BrandingService::DEFAULT_APP_NAME) {
            $defaultFooter = str_replace(BrandingService::DEFAULT_APP_NAME, $brandName, $defaultFooter);
        }

        $settings = [
            'document_title'    => Translator::trans('pdf.procurement.default_title', [], $locale),
            'document_subtitle' => Translator::trans('pdf.procurement.default_subtitle', [], $locale),
            'footer_text'       => $defaultFooter,
        ];

        if ($this->pdo === null) {
            return $settings;
        }

        try {
            $stmt = $this->pdo->query("SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` LIKE 'procurement.pdf_%'");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = (string) $row['setting_key'];
                $val = trim((string) ($row['setting_value'] ?? ''));
                if ($key === 'procurement.pdf_document_title' && $val !== '' && $val !== self::DEFAULT_TITLE) {
                    $settings['document_title'] = $val;
                } elseif ($key === 'procurement.pdf_document_subtitle' && $val !== '' && $val !== self::DEFAULT_SUBTITLE) {
                    $settings['document_subtitle'] = $val;
                } elseif ($key === 'procurement.pdf_footer_text' && $val !== '' && $val !== self::DEFAULT_FOOTER) {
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
        ?string $ua = null,
        ?string $locale = null
    ): void {
        if ($this->pdo === null) {
            return;
        }

        $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $oldSettings = $this->getPdfSettings($locale);

        $pairs = [
            'procurement.pdf_document_title'    => trim($dto->documentTitle) !== '' ? trim($dto->documentTitle) : Translator::trans('pdf.procurement.default_title', [], $locale),
            'procurement.pdf_document_subtitle' => trim($dto->documentSubtitle) !== '' ? trim($dto->documentSubtitle) : Translator::trans('pdf.procurement.default_subtitle', [], $locale),
            'procurement.pdf_footer_text'       => trim($dto->footerText) !== '' ? trim($dto->footerText) : Translator::trans('pdf.procurement.default_footer', [], $locale),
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

    // =========================================================================
    // 2. Dossier-Aufbau & Kapitel-Orchestrierung (Kapitel 1 bis 9 + Prüfsiegel)
    // =========================================================================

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
    /**
     * @param list<AppProcurementGateInstance> $gates
     * @param list<AppProcurementAttachment> $attachments
     * @param list<\App\Models\AppProcurementGateVote> $votes
     * @param list<\App\Models\AppProcurementClarification> $clarifications
     * @param array<string, array<int|string, string>> $assigneeLookups
     * @param list<AppProcurementTestCase> $testCases
     * @param list<AuditLog> $auditLogs
     * @param list<AppProcurementEmail> $emails
     */
    public function generateDossierPdf(
        AppProcurementRequest $request,
        array $gates = [],
        array $attachments = [],
        array $votes = [],
        array $clarifications = [],
        array $assigneeLookups = [],
        array $testCases = [],
        array $auditLogs = [],
        array $emails = [],
        ?string $locale = null,
        bool $excludeInternal = false
    ): string {
        if ($locale !== null) {
            return LocaleContext::runWithLocale(
                $locale,
                fn(): string => $this->generateDossierPdf(
                    $request,
                    $gates,
                    $attachments,
                    $votes,
                    $clarifications,
                    $assigneeLookups,
                    $testCases,
                    $auditLogs,
                    $emails,
                    null,
                    $excludeInternal
                )
            );
        }

        $this->pages           = [];
        $this->currentStream   = '';
        $this->activeRequest   = $request;
        $this->kvRowIndex      = 0;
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

        if (!$excludeInternal && $attachments === [] && $this->pdo !== null) {
            try {
                $procRepo = new \App\Repositories\AppProcurementRepository($this->pdo);
                $attachments = $procRepo->findAttachmentsByProcurementId($request->id);
            } catch (Throwable) {
                $attachments = [];
            }
        }

        if (!$excludeInternal && $emails === [] && $this->pdo !== null) {
            try {
                $emailRepo = new \App\Repositories\AppProcurementEmailRepository($this->pdo);
                $emails = $emailRepo->findByProcurementId($request->id);
            } catch (Throwable) {
                $emails = [];
            }
        }

        if ($excludeInternal) {
            $attachments = array_values(array_filter($attachments, static fn($a): bool => !$a->isInternal));
            $emails      = array_values(array_filter($emails, static fn($e): bool => !$e->isInternal));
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
                            $gTitle = (string) ($gDef['gate_title'] ?? ($gDef['title'] ?? Translator::trans('pdf.procurement.default_qa_gate')));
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

        $settings = $this->getPdfSettings();
        $docTitle    = $settings['document_title'];
        $docSubtitle = $settings['document_subtitle'];
        $this->currentFooterTemplate = $settings['footer_text'];

        $this->startNewPage($request);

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
        $this->addVerticalSpace(10);

        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_1_title'), $request);
        $this->kvRowIndex = 0;
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.request_number'),
            $request->requestNumber,
            Translator::trans('pdf.procurement.fields.status'),
            $request->status->label(),
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.application'),
            $request->applicationName,
            Translator::trans('pdf.procurement.fields.vendor'),
            $request->vendorName,
            $request
        );
        if ($request->vendorContactName !== null || $request->vendorContactEmail !== null) {
            $this->drawKeyValueRow(
                Translator::trans('pdf.procurement.fields.vendor_contact'),
                $request->vendorContactName ?? '–',
                Translator::trans('pdf.procurement.fields.vendor_email'),
                $request->vendorContactEmail ?? '–',
                $request
            );
        }
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.target_version'),
            $request->targetVersion ?? Translator::trans('pdf.procurement.values.version_default'),
            Translator::trans('pdf.procurement.fields.deployment_model'),
            $request->deploymentModel->label(),
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.blueprint'),
            $request->blueprintName ?? Translator::trans('pdf.procurement.values.blueprint_default'),
            Translator::trans('pdf.procurement.fields.service_center'),
            $request->serviceCenterName ?? Translator::trans('pdf.procurement.values.service_center_default'),
            $request
        );

        $vorhabensArt = $request->replacesRequestNumber !== null
            ? Translator::trans('pdf.procurement.values.replacement', ['request_number' => $request->replacesRequestNumber])
            : Translator::trans('pdf.procurement.values.new_procurement');
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.project_type'),
            $vorhabensArt,
            Translator::trans('pdf.procurement.fields.target_ci_type'),
            ucfirst($request->targetCiType),
            $request
        );

        $boDisplay = $request->businessOwnerName ?? '–';
        if ($request->businessOwnerType === 'position' && !empty($request->businessOwnerValue)) {
            $posId = (int) $request->businessOwnerValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $boDisplay = Translator::trans('pdf.procurement.assignees.position_prefix', ['name' => $this->assigneeLookups['positions'][$posId]]);
            }
        } elseif ($request->businessOwnerType === 'role' && !empty($request->businessOwnerValue)) {
            $boDisplay = Translator::trans('pdf.procurement.assignees.role_prefix', ['name' => $this->assigneeLookups['roles'][$request->businessOwnerValue] ?? $request->businessOwnerValue]);
        }

        $faDisplay = $request->functionalAdminName ?? '–';
        if ($request->functionalAdminType === 'position' && !empty($request->functionalAdminValue)) {
            $posId = (int) $request->functionalAdminValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $faDisplay = Translator::trans('pdf.procurement.assignees.position_prefix', ['name' => $this->assigneeLookups['positions'][$posId]]);
            }
        } elseif ($request->functionalAdminType === 'role' && !empty($request->functionalAdminValue)) {
            $faDisplay = Translator::trans('pdf.procurement.assignees.role_prefix', ['name' => $this->assigneeLookups['roles'][$request->functionalAdminValue] ?? $request->functionalAdminValue]);
        }

        $toDisplay = $request->technicalOwnerName ?? '–';
        if ($request->technicalOwnerType === 'position' && !empty($request->technicalOwnerValue)) {
            $posId = (int) $request->technicalOwnerValue;
            if (isset($this->assigneeLookups['positions'][$posId])) {
                $toDisplay = Translator::trans('pdf.procurement.assignees.position_prefix', ['name' => $this->assigneeLookups['positions'][$posId]]);
            }
        } elseif ($request->technicalOwnerType === 'role' && !empty($request->technicalOwnerValue)) {
            $toDisplay = Translator::trans('pdf.procurement.assignees.role_prefix', ['name' => $this->assigneeLookups['roles'][$request->technicalOwnerValue] ?? $request->technicalOwnerValue]);
        }

        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.requester'),
            $request->requesterName ?? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $request->requesterUserId]),
            Translator::trans('pdf.procurement.fields.business_owner'),
            $boDisplay,
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.functional_admin'),
            $faDisplay,
            Translator::trans('pdf.procurement.fields.technical_admin'),
            $toDisplay,
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.cost_center'),
            $request->costCenter ?? '–',
            Translator::trans('pdf.procurement.fields.provisioning_model'),
            $request->deploymentModel->label(),
            $request
        );

        $submittedStr = $request->submittedAt !== null
            ? $this->formatUtcDateTime($request->submittedAt)
            : Translator::trans('pdf.procurement.values.still_draft');
        $completedStr = $request->completedAt !== null
            ? $this->formatUtcDateTime($request->completedAt)
            : ($request->status->allowsTransition()
                ? Translator::trans('pdf.procurement.values.approved_pending')
                : Translator::trans('pdf.procurement.values.in_progress'));
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.submitted_at'),
            $submittedStr,
            Translator::trans('pdf.procurement.fields.completed_at'),
            $completedStr,
            $request
        );

        $oneTimeStr = LocaleFormatter::formatCurrency($request->estimatedOneTimeCost ?? 0.0, $request->currency);
        $annualStr  = LocaleFormatter::formatCurrency($request->estimatedAnnualCost ?? 0.0, $request->currency);
        $tcoStr     = LocaleFormatter::formatCurrency($request->getTotalFirstYearCost(), $request->currency);
        $usersStr   = $request->estimatedUsersCount !== null
            ? Translator::trans('pdf.procurement.values.users_count', ['count' => LocaleFormatter::formatNumber($request->estimatedUsersCount, 0)])
            : Translator::trans('pdf.procurement.values.not_specified');

        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.one_time_cost'),
            $oneTimeStr,
            Translator::trans('pdf.procurement.fields.annual_cost'),
            $annualStr,
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.tco_first_year'),
            $tcoStr,
            Translator::trans('pdf.procurement.fields.planned_users'),
            $usersStr,
            $request
        );

        $threeYearTcoStr = LocaleFormatter::formatCurrency($request->calculateThreeYearTco(), $request->currency);
        $slaInfo = $request->totalSlaPauseMinutes > 0
            ? Translator::trans('pdf.procurement.values.sla_paused_minutes', ['minutes' => LocaleFormatter::formatNumber($request->totalSlaPauseMinutes, 0)])
            : ($request->isSlaPaused()
                ? Translator::trans('pdf.procurement.values.sla_currently_paused')
                : Translator::trans('pdf.procurement.values.sla_running'));
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.three_year_tco'),
            $threeYearTcoStr,
            Translator::trans('pdf.procurement.fields.sla'),
            $slaInfo,
            $request
        );
        $this->addVerticalSpace(10);

        // 2. Bedarfsbegründung & Eingangsformular des Antragstellers
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_2_title'), $request);
        $this->drawFieldBlock(Translator::trans('pdf.procurement.fields.project_title'), $request->title, $request);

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
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.intake_data'), false, $request);
        } else {
            foreach ($request->intakeData as $k => $v) {
                $label = $schemaLabels[$k] ?? (string) $k;
                $valStr = $this->normalizeFieldDisplayValue($v, $intakeOptionsMap[$k] ?? []);
                $this->drawFieldBlock($label, $valStr, $request);
            }
        }
        $this->addVerticalSpace(10);

        // 3. Detaillierte Fachprüfungen (Phasen & Prüf-Gates)
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_3_title'), $request);

        if ($gates === []) {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.gates'), false, $request);
        } else {
            $currentStage = null;
            foreach ($gates as $gate) {
                if ($currentStage !== $gate->stageKey) {
                    $currentStage = $gate->stageKey;
                    $this->ensureSpace(48.0, $request);
                    $this->drawSubHeading($gate->stageTitle, $request);
                }

                $this->drawGateBlock($gate, $request, $testCasesByGate);
            }
        }
        $this->addVerticalSpace(8);

        // 4. Konsolidierte Betriebsauflagen
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_4_title'), $request);
        $conditionsText = $request->compiledConditionsText;
        if ($conditionsText === null || trim($conditionsText) === '') {
            $gateConditions = [];
            foreach ($gates as $g) {
                if ($g->conditionsText !== null && trim($g->conditionsText) !== '') {
                    $gateConditions[] = Translator::trans('pdf.procurement.conditions.from_gate_bullet', [
                        'gate'       => $g->gateTitle,
                        'conditions' => trim($g->conditionsText),
                    ]);
                }
            }
            if ($gateConditions !== []) {
                $conditionsText = implode("\n\n", $gateConditions);
            }
        }

        if ($conditionsText !== null && trim($conditionsText) !== '') {
            $this->drawHighlightedBox(Translator::trans('pdf.procurement.conditions.box_title'), $conditionsText, $request, 'warning');
        } else {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.conditions'), false, $request);
        }
        $this->addVerticalSpace(10);

        // 5. Revisionssichere Freigabe- & Entscheidungstabelle
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_5_title'), $request);
        $votesByGate = [];
        foreach ($votes as $v) {
            $votesByGate[$v->gateInstanceId][] = $v;
        }

        if ($gates === []) {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.decisions'), false, $request);
        } else {
            foreach ($gates as $gate) {
                $decider = $gate->decidedByName
                    ?? ($gate->decidedByUserId !== null
                        ? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $gate->decidedByUserId])
                        : '–');
                if ($gate->onBehalfOfName !== null) {
                    $decider = Translator::trans('pdf.procurement.gates.on_behalf_of', [
                        'name'      => $decider,
                        'principal' => $gate->onBehalfOfName,
                    ]);
                }
                $dateStr = $gate->decidedAt !== null
                    ? $this->formatUtcDateTime($gate->decidedAt)
                    : Translator::trans('pdf.procurement.values.date_pending');
                $aiBadge = $gate->aiAssisted ? Translator::trans('pdf.procurement.decisions.badge_ai_assisted') : '';
                $quorumBadge = $gate->requiredApprovalsCount > 1
                    ? Translator::trans('pdf.procurement.decisions.badge_quorum', [
                        'received' => $gate->approvalsReceivedCount,
                        'required' => $gate->requiredApprovalsCount,
                    ])
                    : '';
                $adhocBadge = $gate->isAdhoc ? Translator::trans('pdf.procurement.decisions.badge_adhoc') : '';
                $line = Translator::trans('pdf.procurement.decisions.line', [
                    'status'  => $gate->status->label(),
                    'gate'    => $gate->gateTitle,
                    'decider' => $decider,
                    'date'    => $dateStr,
                    'quorum'  => $quorumBadge,
                    'adhoc'   => $adhocBadge,
                    'ai'      => $aiBadge,
                ]);
                $this->drawWrappedBullet($line, 46.0, 56.0, 8.4, true, self::COLOR_TEXT_MAIN, $request);

                if (isset($votesByGate[$gate->id])) {
                    foreach ($votesByGate[$gate->id] as $v) {
                        $voter = $v->voterName ?? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $v->userId]);
                        if ($v->onBehalfOfName !== null) {
                            $voter = Translator::trans('pdf.procurement.gates.on_behalf_of', [
                                'name'      => $voter,
                                'principal' => $v->onBehalfOfName,
                            ]);
                        }
                        $vLine = Translator::trans('pdf.procurement.decisions.vote_line', [
                            'status'     => $v->voteStatus->label(),
                            'voter'      => $voter,
                            'date'       => $this->formatUtcDateTime($v->createdAt),
                            'comment'    => $v->decisionComment
                                ? Translator::trans('pdf.procurement.decisions.vote_comment_part', ['comment' => $v->decisionComment])
                                : '',
                            'conditions' => $v->conditionsText
                                ? Translator::trans('pdf.procurement.decisions.vote_conditions_part', ['conditions' => $v->conditionsText])
                                : '',
                        ]);
                        $this->drawWrappedBullet($vLine, 58.0, 68.0, 8.2, false, self::COLOR_TEXT_MUTED, $request);
                    }
                }
                $this->addVerticalSpace(2.5);
            }
        }
        $this->addVerticalSpace(10);

        // 6. Test- & Qualitätssicherungs-Protokoll (Technisch & Fachlich)
        $this->ensureSpace(50.0, $request);
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_6_title'), $request);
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

            $summaryStats = Translator::trans('pdf.procurement.qa.summary_stats', [
                'total'      => $tcTotal,
                'passed'     => $tcPassed,
                'conditions' => $tcWithCond,
                'failed'     => $tcFailed,
                'pending'    => $tcPending,
            ]);
            $qaStatus = ($tcFailed === 0 && $tcTotal > 0 && $tcPending === 0)
                ? Translator::trans('pdf.procurement.qa.status_ready')
                : ($tcFailed > 0
                    ? Translator::trans('pdf.procurement.qa.status_blocked', ['count' => $tcFailed])
                    : ($tcPending > 0
                        ? Translator::trans('pdf.procurement.qa.status_pending', ['count' => $tcPending])
                        : Translator::trans('pdf.procurement.qa.status_empty')));

            $qaTone = $tcFailed > 0 ? 'danger' : ($tcPending > 0 || $tcWithCond > 0 ? 'warning' : 'success');
            $this->drawHighlightedBox(
                $summaryStats,
                Translator::trans('pdf.procurement.qa.status_box_body', ['status' => $qaStatus]),
                $request,
                $qaTone
            );

            $this->drawParagraph(Translator::trans('pdf.procurement.qa.detailed_matrix_heading'), true, $request);
            $this->addVerticalSpace(4);

            foreach ($testCases as $tc) {
                $this->ensureSpace(42.0, $request);
                $gTitle = $gateTitles[$tc->gateInstanceId] ?? Translator::trans('pdf.procurement.values.gate_fallback', ['id' => $tc->gateInstanceId]);
                $execName = $tc->executedByName
                    ?? ($tc->executedByUserId ? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $tc->executedByUserId]) : null);
                $execInfo = $execName !== null ? Translator::trans('pdf.procurement.qa.executed_by', ['name' => $execName]) : '';
                $execDate = $tc->executedAt !== null ? Translator::trans('pdf.procurement.qa.executed_at', ['date' => $this->formatUtcDateTime($tc->executedAt)]) : '';
                $statusTag = '[' . $tc->testStatus->label() . ']';

                $header = sprintf('• %s %s (%s)%s', $statusTag, $tc->testCaseTitle, $gTitle, $execInfo . $execDate);
                $this->drawWrappedBullet($header, 48.0, 58.0, 8.5, true, self::COLOR_TEXT_MAIN, $request);

                if ($tc->createdByName !== null && $tc->createdByName !== $tc->executedByName) {
                    $crDate = $this->formatUtcDateTime($tc->createdAt);
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.created_by', ['name' => $tc->createdByName, 'date' => $crDate]),
                        58.0,
                        66.0,
                        8.2,
                        false,
                        self::COLOR_TEXT_MUTED,
                        $request
                    );
                }

                if ($tc->expectedBehavior !== null && trim($tc->expectedBehavior) !== '') {
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.expected', ['text' => trim($tc->expectedBehavior)]),
                        58.0,
                        66.0,
                        8.3,
                        false,
                        self::COLOR_TEXT_MAIN,
                        $request
                    );
                }

                if ($tc->actualResult !== null && trim($tc->actualResult) !== '') {
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.actual', ['text' => trim($tc->actualResult)]),
                        58.0,
                        66.0,
                        8.3,
                        false,
                        self::COLOR_TEXT_MAIN,
                        $request
                    );
                } elseif ($tc->testStatus === ProcurementTestStatus::PENDING) {
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.actual_pending'),
                        58.0,
                        66.0,
                        8.3,
                        false,
                        self::COLOR_TEXT_MUTED,
                        $request
                    );
                }

                if (!empty($tc->screenshots)) {
                    $scList = [];
                    foreach ($tc->screenshots as $sc) {
                        $scList[] = Translator::trans('pdf.procurement.qa.screenshot_item', [
                            'filename' => $sc->originalFilename,
                            'size'     => LocaleFormatter::formatNumber($sc->fileSizeBytes / 1024, 1),
                            'hash'     => substr($sc->sha256Hash, 0, 16),
                        ]);
                    }
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.screenshots', ['list' => implode('; ', $scList)]),
                        58.0,
                        66.0,
                        8.1,
                        false,
                        self::COLOR_TEXT_MUTED,
                        $request
                    );
                }
                $this->drawHorizontalRule(48.0, 550.0, self::COLOR_BORDER, 0.4);
                $this->addVerticalSpace(5);
            }
            $this->addVerticalSpace(6);
        } elseif ($plannedTestCases !== []) {
            $this->drawParagraph(
                Translator::trans('pdf.procurement.qa.planned_heading', ['count' => count($plannedTestCases)]),
                true,
                $request
            );
            $this->drawParagraph(Translator::trans('pdf.procurement.qa.planned_status'), false, $request);
            $this->addVerticalSpace(6);

            foreach ($plannedTestCases as $ptc) {
                $this->ensureSpace(32.0, $request);
                $header = Translator::trans('pdf.procurement.qa.planned_item', [
                    'title' => $ptc['title'],
                    'gate'  => $ptc['gate_title'],
                ]);
                $this->drawWrappedBullet($header, 48.0, 58.0, 8.5, true, self::COLOR_TEXT_MAIN, $request);
                if ($ptc['expected'] !== '') {
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.qa.expected', ['text' => $ptc['expected']]),
                        58.0,
                        66.0,
                        8.3,
                        false,
                        self::COLOR_TEXT_MAIN,
                        $request
                    );
                }
                $this->drawWrappedBullet(
                    Translator::trans('pdf.procurement.qa.planned_actual_pending'),
                    58.0,
                    66.0,
                    8.3,
                    false,
                    self::COLOR_TEXT_MUTED,
                    $request
                );
                $this->drawHorizontalRule(48.0, 550.0, self::COLOR_BORDER, 0.4);
                $this->addVerticalSpace(5);
            }
            $this->addVerticalSpace(6);
        } else {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.qa'), false, $request);
            $this->addVerticalSpace(8);
        }

        // 7. Dokumentierte Rückfragen & Netto-SLA-Klärungsschleifen
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_7_title'), $request);
        if ($clarifications !== []) {
            foreach ($clarifications as $c) {
                $this->ensureSpace(36.0, $request);
                $qAuthor   = $c->requestedByName ?? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $c->requestedByUserId]);
                $qDate     = $this->formatUtcDateTime($c->createdAt);
                $gateLabel = $c->gateTitle ?? Translator::trans('pdf.procurement.values.gate_fallback', ['id' => $c->gateInstanceId]);
                $this->drawWrappedBullet(
                    Translator::trans('pdf.procurement.clarifications.header', [
                        'gate'   => $gateLabel,
                        'author' => $qAuthor,
                        'date'   => $qDate,
                    ]),
                    48.0,
                    58.0,
                    8.5,
                    true,
                    self::COLOR_TEXT_MAIN,
                    $request
                );
                $this->drawWrappedBullet(
                    Translator::trans('pdf.procurement.clarifications.question', ['question' => $c->question]),
                    58.0,
                    66.0,
                    8.4,
                    false,
                    self::COLOR_TEXT_MAIN,
                    $request
                );
                if ($c->isAnswered()) {
                    $aAuthor = $c->answeredByName
                        ?? ($c->answeredByUserId ? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $c->answeredByUserId]) : '–');
                    $aDate   = $c->answeredAt !== null ? $this->formatUtcDateTime($c->answeredAt) : '';
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.clarifications.answer', [
                            'author' => $aAuthor,
                            'date'   => $aDate,
                            'answer' => (string) $c->answer,
                        ]),
                        58.0,
                        66.0,
                        8.4,
                        false,
                        self::COLOR_SUCCESS_DARK,
                        $request
                    );
                } else {
                    $this->drawWrappedBullet(
                        Translator::trans('pdf.procurement.clarifications.open_status'),
                        58.0,
                        66.0,
                        8.3,
                        true,
                        self::COLOR_WARNING_DARK,
                        $request
                    );
                }
                $this->drawHorizontalRule(48.0, 550.0, self::COLOR_BORDER, 0.4);
                $this->addVerticalSpace(5);
            }
            $this->addVerticalSpace(6);
        } else {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.clarifications'), false, $request);
            $this->addVerticalSpace(8);
        }

        // 8. Verknüpfte Betriebs-Artefakte (Transition) & Anlagenverzeichnis
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_8_title'), $request);
        $this->kvRowIndex = 0;
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.cmdb_ci'),
            $request->linkedCmdbCiId !== null
                ? Translator::trans('pdf.procurement.values.cmdb_ci_id', ['id' => $request->linkedCmdbCiId])
                : Translator::trans('pdf.procurement.values.not_transferred'),
            Translator::trans('pdf.procurement.fields.sam_contract'),
            $request->linkedContractId !== null
                ? Translator::trans('pdf.procurement.values.sam_contract_id', ['id' => $request->linkedContractId])
                : Translator::trans('pdf.procurement.values.not_created'),
            $request
        );
        $this->drawKeyValueRow(
            Translator::trans('pdf.procurement.fields.sam_license'),
            $request->linkedLicenseId !== null
                ? Translator::trans('pdf.procurement.values.sam_license_id', ['id' => $request->linkedLicenseId])
                : Translator::trans('pdf.procurement.values.not_created'),
            Translator::trans('pdf.procurement.fields.rollout_change'),
            $request->linkedChangeTicketId !== null
                ? Translator::trans('pdf.procurement.values.change_id', ['id' => $request->linkedChangeTicketId])
                : Translator::trans('pdf.procurement.values.not_created'),
            $request
        );
        $this->addVerticalSpace(8);

        if ($attachments === []) {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.attachments'), false, $request);
        } else {
            $this->drawParagraph(Translator::trans('pdf.procurement.attachments.heading'), true, $request);
            $this->addVerticalSpace(3);
            foreach ($attachments as $att) {
                $aiNote = $att->extractionStatus === 'completed'
                    ? Translator::trans('pdf.procurement.attachments.ai_extracted')
                    : '';
                $attLine = Translator::trans('pdf.procurement.attachments.line', [
                    'category' => $att->documentCategory->label(),
                    'filename' => $att->originalFilename,
                    'size'     => LocaleFormatter::formatNumber($att->fileSizeBytes / 1024, 1),
                    'ai_note'  => $aiNote,
                    'hash'     => $att->sha256Hash,
                ]);
                $this->drawWrappedBullet($attLine, 48.0, 58.0, 8.2, false, self::COLOR_TEXT_MAIN, $request);
            }
        }
        $this->addVerticalSpace(10);

        // 9. Chronologie & Audit-Trail der Statuswechsel
        $this->drawAuditLogSection($auditLogs, $request);

        // 10. Kompakte Übersicht der E-Mail-Korrespondenz (Hersteller & Beteiligte, F-072)
        $this->drawEmailCorrespondenceSection($emails, $attachments, $request);

        // Kryptografisches Integritätssiegel im Revisions-Kartenstil (docs/gui_guidelines.md --revisor)
        $sealPayload = $request->requestNumber . '|' . $request->applicationName . '|' . $request->status->value . '|' . count($gates);
        $sealHash = hash('sha256', $sealPayload);
        $this->drawIntegritySealBox($sealHash, $request);

        // Letzte Seite abschließen
        $this->finishCurrentPage();

        return $this->compilePdfDocument($docTitle, $request->requestNumber);
    }

    // =========================================================================
    // 3. Seitenumbruch-Steuerung & Visuelle PDF-Komponenten (Karten, Badges, Tabellen)
    // =========================================================================

    private function startNewPage(?AppProcurementRequest $request = null): void
    {
        $req = $request ?? $this->activeRequest;
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';
        $this->cursorY = 785.0;

        // Kopfzeile im Design von docs/gui_guidelines.md (--bg-body #f1f5f9, --border-color #e2e8f0, --primary Akzent)
        $reqNum = $req !== null ? $req->requestNumber : '';
        $isDraft = $req !== null ? !$req->status->allowsTransition() : true;
        $statusTag = $isDraft
            ? Translator::trans('pdf.procurement.header_draft_tag')
            : Translator::trans('pdf.procurement.header_approved_tag');
        $headerRight = trim($reqNum . ' ' . $statusTag);

        $this->currentStream .= sprintf("%s rg %.1f 796 %.1f 22 re f\n", self::COLOR_BG_BODY, self::PAGE_LEFT, self::CONTENT_WIDTH);
        $this->currentStream .= sprintf("%s rg %.1f 796 3.5 22 re f\n", self::COLOR_PRIMARY, self::PAGE_LEFT);
        $this->drawTextAt(50.0, 804.0, Translator::trans('pdf.procurement.header_brand'), 8.0, true, self::COLOR_TEXT_MAIN);
        $rightX = $this->calculateRightAlignedX($headerRight, 8.0, true, self::PAGE_RIGHT - 8.0);
        $this->drawTextAt(max(320.0, $rightX), 804.0, $headerRight, 8.0, true, $isDraft ? self::COLOR_WARNING_DARK : self::COLOR_SUCCESS_DARK);
        $this->drawHorizontalRule(self::PAGE_LEFT, self::PAGE_RIGHT, self::COLOR_BORDER_DARK, 0.6, 796.0);
        $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
        $this->cursorY = 778.0;
    }

    private function finishCurrentPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }
    }

    private function ensureSpace(float $neededPoints, ?AppProcurementRequest $request = null): void
    {
        if ($this->cursorY - $neededPoints < self::PAGE_BOTTOM_LIMIT) {
            $this->startNewPage($request ?? $this->activeRequest);
        }
    }

    private function addVerticalSpace(float $pts): void
    {
        $this->cursorY -= $pts;
    }

    private function drawTitleBanner(string $title, string $subtitle, AppProcurementRequest $request): void
    {
        // Dynamischer mehrzeiliger Umbruch für Titel, Untertitel und Anwendungszeile
        $titleLines = $this->wrapTextToWidth($title, 375.0, 11.5, true);
        $subText    = $subtitle . ' | ' . Translator::trans('pdf.procurement.banner_file_label', ['request_number' => $request->requestNumber]);
        $subLines   = $this->wrapTextToWidth($subText, 485.0, 8.3, false);

        $appSummary = $request->applicationName
            . ($request->targetVersion !== null && trim($request->targetVersion) !== '' ? ' (' . $request->targetVersion . ')' : '')
            . ' – ' . $request->vendorName;
        $appLines   = $this->wrapTextToWidth($appSummary, 485.0, 9.2, true);

        $bannerHeight = 16.0
            + (count($titleLines) * 14.0)
            + (count($subLines) * 11.0)
            + (count($appLines) * 12.0);

        $this->ensureSpace($bannerHeight + 8.0, $request);

        $topY = $this->cursorY;
        $bottomY = $topY - $bannerHeight;

        // Dunkles Schieferblau (--bg-sidebar #0f172a) mit Primärblau-Akzentbalken (--primary #2563eb)
        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f %.1f %.1f re f\n",
            self::COLOR_BG_SIDEBAR,
            self::PAGE_LEFT,
            $bottomY,
            self::CONTENT_WIDTH,
            $bannerHeight
        );
        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f 4.5 %.1f re f\n",
            self::COLOR_PRIMARY,
            self::PAGE_LEFT,
            $bottomY,
            $bannerHeight
        );

        // Status-Badge oben rechts im Banner
        [$badgeBg, $badgeFg] = $this->resolveStatusColors($request->status);
        $this->drawBadgeRight(
            $request->status->label(),
            self::PAGE_RIGHT - 10.0,
            $topY - 19.0,
            $badgeBg,
            $badgeFg
        );

        $lineY = $topY - 16.0;
        foreach ($titleLines as $tLine) {
            $this->drawTextAt(52.0, $lineY, $tLine, 11.5, true, self::COLOR_WHITE);
            $lineY -= 14.0;
        }

        $lineY -= 1.0;
        foreach ($appLines as $aLine) {
            $this->drawTextAt(52.0, $lineY, $aLine, 9.2, true, '0.75 0.86 1.00');
            $lineY -= 12.0;
        }

        foreach ($subLines as $sLine) {
            $this->drawTextAt(52.0, $lineY, $sLine, 8.2, false, '0.82 0.87 0.94');
            $lineY -= 11.0;
        }

        $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
        $this->cursorY = $bottomY - 6.0;
    }

    private function drawSectionHeading(string $heading, ?AppProcurementRequest $request = null): void
    {
        $req = $request ?? $this->activeRequest;
        $lines = $this->wrapTextToWidth($heading, 490.0, 9.8, true);
        $boxHeight = 8.0 + (count($lines) * 12.5);

        // Mindestens Überschrift + erster Inhaltsblock müssen noch auf die Seite passen
        $this->ensureSpace($boxHeight + 34.0, $req);

        $topY = $this->cursorY;
        $bottomY = $topY - $boxHeight;

        // Karte im Stil von docs/gui_guidelines.md: --bg-body Fläche, --border-color Rahmen, --primary Akzentbalken
        $this->currentStream .= sprintf(
            "%s rg %s RG 0.5 w %.1f %.1f %.1f %.1f re B\n",
            self::COLOR_BG_BODY,
            self::COLOR_BORDER,
            self::PAGE_LEFT,
            $bottomY,
            self::CONTENT_WIDTH,
            $boxHeight
        );
        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f 3.5 %.1f re f\n",
            self::COLOR_PRIMARY,
            self::PAGE_LEFT,
            $bottomY,
            $boxHeight
        );

        $textY = $topY - 12.5;
        foreach ($lines as $line) {
            $this->drawTextAt(50.0, $textY, $line, 9.8, true, self::COLOR_TEXT_MAIN);
            $textY -= 12.5;
        }

        $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
        $this->cursorY = $bottomY - 6.0;
    }

    private function drawSubHeading(string $subHeading, ?AppProcurementRequest $request = null): void
    {
        $req = $request ?? $this->activeRequest;
        $lines = $this->wrapTextToWidth($subHeading, 495.0, 9.2, true);
        $needed = (count($lines) * 12.0) + 8.0;
        $this->ensureSpace($needed + 28.0, $req);

        $this->addVerticalSpace(2.0);
        foreach ($lines as $line) {
            $this->drawTextAt(44.0, $this->cursorY - 10.0, $line, 9.2, true, self::COLOR_PRIMARY_DARK);
            $this->cursorY -= 12.0;
        }
        $this->drawHorizontalRule(44.0, self::PAGE_RIGHT, self::COLOR_BORDER, 0.5, $this->cursorY + 1.0);
        $this->cursorY -= 4.0;
    }

    /**
     * Zweispaltige Steckbrief-Zeile mit dynamischem, mehrzeiligem Zeilenumbruch
     * (kein Abschneiden langer Eingaben über truncate).
     */
    private function drawKeyValueRow(
        string $label1,
        string $val1,
        string $label2,
        string $val2,
        ?AppProcurementRequest $request = null
    ): void {
        $req = $request ?? $this->activeRequest;

        // Spaltengeometrie innerhalb von 40..555 (515pt):
        // Spalte 1: Label x=46..154 (108pt), Wert x=156..294 (138pt)
        // Spalte 2: Label x=304..414 (110pt), Wert x=416..549 (133pt)
        $lbl1Lines = $this->wrapTextToWidth($label1, 106.0, 8.2, true);
        $val1Lines = $this->wrapTextToWidth($val1 !== '' ? $val1 : '–', 136.0, 8.4, false);
        $lbl2Lines = $this->wrapTextToWidth($label2, 108.0, 8.2, true);
        $val2Lines = $this->wrapTextToWidth($val2 !== '' ? $val2 : '–', 132.0, 8.4, false);

        $maxLines = max(count($lbl1Lines), count($val1Lines), count($lbl2Lines), count($val2Lines));
        $lineHeight = 10.8;
        $rowHeight  = max(16.0, ($maxLines * $lineHeight) + 5.5);

        $this->ensureSpace($rowHeight + 2.0, $req);

        $topY    = $this->cursorY;
        $bottomY = $topY - $rowHeight;

        // Dezentes Zebra-Streifenmuster gemäß Tabellen-Richtlinie
        $bgColor = ($this->kvRowIndex % 2 === 1) ? self::COLOR_BG_SUBTLE : self::COLOR_BG_SURFACE;
        $this->kvRowIndex++;

        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f %.1f %.1f re f\n",
            $bgColor,
            self::PAGE_LEFT,
            $bottomY,
            self::CONTENT_WIDTH,
            $rowHeight
        );

        // Vertikale Mitteltrennlinie zwischen Spalte 1 und Spalte 2
        $this->currentStream .= sprintf(
            "%s RG 0.4 w 298.0 %.1f m 298.0 %.1f l S\n",
            self::COLOR_BORDER,
            $topY,
            $bottomY
        );

        // Textzeilen zeichnen
        for ($i = 0; $i < $maxLines; $i++) {
            $y = $topY - 10.5 - ($i * $lineHeight);
            if (isset($lbl1Lines[$i])) {
                $this->drawTextAt(46.0, $y, $lbl1Lines[$i], 8.2, true, self::COLOR_TEXT_MUTED);
            }
            if (isset($val1Lines[$i])) {
                $this->drawTextAt(156.0, $y, $val1Lines[$i], 8.4, false, self::COLOR_TEXT_MAIN);
            }
            if (isset($lbl2Lines[$i])) {
                $this->drawTextAt(304.0, $y, $lbl2Lines[$i], 8.2, true, self::COLOR_TEXT_MUTED);
            }
            if (isset($val2Lines[$i])) {
                $this->drawTextAt(416.0, $y, $val2Lines[$i], 8.4, false, self::COLOR_TEXT_MAIN);
            }
        }

        // Untere Rahmenlinie der Zeile
        $this->drawHorizontalRule(self::PAGE_LEFT, self::PAGE_RIGHT, self::COLOR_BORDER, 0.45, $bottomY);
        $this->cursorY = $bottomY;
    }

    /**
     * Formularfeld-Block (Kapitel 2) mit mehrzeiligem Label- und Wert-Umbruch,
     * auch für lange mehrabsätzige Freitextbeschreibungen über Seitenumbrüche hinweg.
     */
    private function drawFieldBlock(string $label, string $value, AppProcurementRequest $request): void
    {
        $labelLines = $this->wrapTextToWidth($label . ':', 495.0, 8.4, true);
        $valueLines = $this->wrapTextToWidth($value !== '' ? $value : '–', 490.0, 8.5, false);

        // Stelle sicher, dass zumindest das Label und die erste Wertzeile zusammenbleiben
        $minNeeded = (count($labelLines) * 11.0) + 16.0;
        $this->ensureSpace($minNeeded, $request);

        foreach ($labelLines as $lLine) {
            $this->ensureSpace(12.0, $request);
            $this->drawTextAt(46.0, $this->cursorY - 9.0, $lLine, 8.4, true, self::COLOR_TEXT_MUTED);
            $this->cursorY -= 11.0;
        }

        foreach ($valueLines as $vLine) {
            $this->ensureSpace(12.0, $request);
            $this->drawTextAt(52.0, $this->cursorY - 9.0, $vLine, 8.5, false, self::COLOR_TEXT_MAIN);
            $this->cursorY -= 11.2;
        }

        $this->drawHorizontalRule(46.0, self::PAGE_RIGHT, self::COLOR_BORDER, 0.35, $this->cursorY - 1.5);
        $this->cursorY -= 5.0;
    }

    /**
     * Zeichnet eine Prüfschritt-Karte (Gate) im Stil von .proc-gate-card (docs/gui_guidelines.md)
     * mit farbigem Status-Badge und vollständigem mehrzeiligem Textumbruch.
     *
     * @param array<int, list<AppProcurementTestCase>> $testCasesByGate
     */
    private function drawGateBlock(AppProcurementGateInstance $gate, AppProcurementRequest $request, array $testCasesByGate = []): void
    {
        $statusLabel   = $gate->status->label();
        $gateHeaderStr = Translator::trans('pdf.procurement.gates.header', ['title' => $gate->gateTitle, 'status' => $statusLabel]);
        $assigneeStr   = Translator::trans('pdf.procurement.gates.assignee', ['assignee' => $this->formatAssigneeLabel($gate)]);

        // Mehrzeiliger Umbruch für Gate-Titel (links neben dem Status-Badge) und Zuständigkeit
        $titleLines    = $this->wrapTextToWidth($gateHeaderStr, 365.0, 9.0, true);
        $assigneeLines = $this->wrapTextToWidth($assigneeStr, 480.0, 8.0, false);

        $headerHeight  = 8.0 + (count($titleLines) * 11.5) + (count($assigneeLines) * 10.5);
        $this->ensureSpace($headerHeight + 36.0, $request);

        [$accentColor, $badgeBg, $badgeFg] = $this->resolveGateStatusColors($gate->status);

        $topY    = $this->cursorY;
        $bottomY = $topY - $headerHeight;

        // Gate-Kartenkopf (--bg-body mit Rahmen --border-color und linkem Status-Akzentbalken)
        $this->currentStream .= sprintf(
            "%s rg %s RG 0.5 w 44.0 %.1f 511.0 %.1f re B\n",
            self::COLOR_BG_BODY,
            self::COLOR_BORDER_DARK,
            $bottomY,
            $headerHeight
        );
        $this->currentStream .= sprintf(
            "%s rg 44.0 %.1f 3.5 %.1f re f\n",
            $accentColor,
            $bottomY,
            $headerHeight
        );

        // Semantisches Status-Badge oben rechts im Gate-Header
        $this->drawBadgeRight($statusLabel, 549.0, $topY - 14.5, $badgeBg, $badgeFg);

        $y = $topY - 11.5;
        foreach ($titleLines as $tLine) {
            $this->drawTextAt(52.0, $y, $tLine, 9.0, true, self::COLOR_TEXT_MAIN);
            $y -= 11.5;
        }
        foreach ($assigneeLines as $aLine) {
            $this->drawTextAt(52.0, $y, $aLine, 8.0, false, self::COLOR_TEXT_MUTED);
            $y -= 10.5;
        }

        $this->cursorY = $bottomY - 4.0;

        // Prüfer und Entscheidungszeitpunkt (falls bereits entschieden) – mehrzeilig umgebrochen
        if ($gate->decidedAt !== null || $gate->decidedByName !== null || $gate->decidedByUserId !== null) {
            $decider = $gate->decidedByName
                ?? ($gate->decidedByUserId ? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $gate->decidedByUserId]) : '–');
            if ($gate->onBehalfOfName !== null) {
                $decider = Translator::trans('pdf.procurement.gates.on_behalf_of', [
                    'name'      => $decider,
                    'principal' => $gate->onBehalfOfName,
                ]);
            }
            $decDate = $gate->decidedAt !== null
                ? $this->formatUtcDateTime($gate->decidedAt)
                : Translator::trans('pdf.procurement.values.date_open');
            $decLine = Translator::trans('pdf.procurement.gates.decision_line', [
                'status'  => $gate->status->label(),
                'decider' => $decider,
                'date'    => $decDate,
            ]);
            $this->drawWrappedBullet($decLine, 52.0, 62.0, 8.4, true, self::COLOR_PRIMARY_DARK, $request);
        }

        // Test- & Qualitätssicherungs-Kurzstatus für dieses Gate – mehrzeilig umgebrochen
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
            $tcSummary = Translator::trans('pdf.procurement.gates.qa_summary', [
                'total'      => $tcTotal,
                'passed'     => $tcPassed,
                'conditions' => $tcWithCond,
                'failed'     => $tcFailed,
                'pending'    => $tcPending,
            ]);
            $this->drawWrappedBullet($tcSummary, 52.0, 62.0, 8.3, true, self::COLOR_PRIMARY_DARK, $request);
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
                $rawStr = $this->normalizeFieldDisplayValue($fVal, $fieldOptions[$fKey] ?? []);
                $this->drawWrappedBullet('• ' . $lbl . ': ' . $rawStr, 52.0, 62.0, 8.4, false, self::COLOR_TEXT_MAIN, $request);
            }
        } elseif ($gate->status->value === 'skipped_by_condition') {
            $this->drawWrappedBullet(
                Translator::trans('pdf.procurement.gates.skipped_note'),
                52.0,
                62.0,
                8.3,
                false,
                self::COLOR_TEXT_MUTED,
                $request
            );
        }

        if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
            $this->addVerticalSpace(2.0);
            $this->drawHighlightedBox(
                Translator::trans('pdf.procurement.gates.conditions_title', ['gate' => $gate->gateTitle]),
                $gate->conditionsText,
                $request,
                'warning'
            );
        }

        if ($gate->decisionComment !== null && trim($gate->decisionComment) !== '' && $gate->status->value !== 'skipped_by_condition') {
            $this->drawWrappedBullet(
                Translator::trans('pdf.procurement.gates.comment_line', ['comment' => $gate->decisionComment]),
                52.0,
                62.0,
                8.4,
                false,
                self::COLOR_TEXT_MAIN,
                $request
            );
        }

        $this->drawHorizontalRule(44.0, self::PAGE_RIGHT, self::COLOR_BORDER, 0.4, $this->cursorY - 2.0);
        $this->cursorY -= 8.0;
    }

    /**
     * Zeichnet eine farblich akzentuierte Callout-Box (analog .proc-banner in docs/gui_guidelines.md)
     * mit mehrzeiligem Titel- und Inhaltsumbruch sowie Seitenumbruch-Schutz bei sehr langen Texten.
     */
    private function drawHighlightedBox(
        string $title,
        string $body,
        AppProcurementRequest $request,
        string $tone = 'warning'
    ): void {
        [$bg, $border, $titleColor] = match ($tone) {
            'danger'  => [self::COLOR_DANGER_SOFT, self::COLOR_DANGER, self::COLOR_DANGER_DARK],
            'success' => [self::COLOR_SUCCESS_SOFT, self::COLOR_SUCCESS, self::COLOR_SUCCESS_DARK],
            'info'    => [self::COLOR_PRIMARY_SOFT, self::COLOR_PRIMARY, self::COLOR_PRIMARY_DARK],
            'revisor' => [self::COLOR_REVISOR_SOFT, self::COLOR_REVISOR, self::COLOR_REVISOR],
            default   => [self::COLOR_WARNING_SOFT, self::COLOR_WARNING, self::COLOR_WARNING_DARK],
        };

        $titleLines = $this->wrapTextToWidth($title, 480.0, 8.5, true);
        $bodyLines  = $this->wrapTextToWidth($body, 480.0, 8.4, false);

        // Falls der Block auf eine einzelne Seite passt, als geschlossene Box zeichnen;
        // bei extrem langen Auflagen (> 40 Zeilen) seitenweise in Teilboxen aufteilen.
        $chunks = array_chunk($bodyLines, 42);
        if ($chunks === []) {
            $chunks = [['–']];
        }

        foreach ($chunks as $chunkIdx => $chunkLines) {
            $chunkTitleLines = $chunkIdx === 0
                ? $titleLines
                : $this->wrapTextToWidth($title . ' ' . Translator::trans('pdf.procurement.continuation_suffix'), 480.0, 8.5, true);
            $boxHeight = 10.0 + (count($chunkTitleLines) * 11.5) + (count($chunkLines) * 11.0);
            $this->ensureSpace($boxHeight + 6.0, $request);

            $topY    = $this->cursorY;
            $bottomY = $topY - $boxHeight;

            $this->currentStream .= sprintf(
                "%s rg %s RG 0.6 w 48.0 %.1f 507.0 %.1f re B\n",
                $bg,
                $border,
                $bottomY,
                $boxHeight
            );
            $this->currentStream .= sprintf(
                "%s rg 48.0 %.1f 3.5 %.1f re f\n",
                $border,
                $bottomY,
                $boxHeight
            );

            $y = $topY - 11.5;
            foreach ($chunkTitleLines as $tLine) {
                $this->drawTextAt(56.0, $y, $tLine, 8.5, true, $titleColor);
                $y -= 11.5;
            }
            foreach ($chunkLines as $bLine) {
                $this->drawTextAt(56.0, $y, $bLine, 8.4, false, self::COLOR_TEXT_MAIN);
                $y -= 11.0;
            }

            $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
            $this->cursorY = $bottomY - 6.0;
        }
    }

    /**
     * Zeichnet das kryptografische SHA-256-Integritätssiegel im Revisions-Design (--revisor).
     */
    private function drawIntegritySealBox(string $sealHash, AppProcurementRequest $request): void
    {
        $this->ensureSpace(46.0, $request);
        $this->addVerticalSpace(6.0);

        $boxHeight = 36.0;
        $topY      = $this->cursorY;
        $bottomY   = $topY - $boxHeight;

        $this->currentStream .= sprintf(
            "%s rg %s RG 0.6 w %.1f %.1f %.1f %.1f re B\n",
            self::COLOR_REVISOR_SOFT,
            self::COLOR_REVISOR,
            self::PAGE_LEFT,
            $bottomY,
            self::CONTENT_WIDTH,
            $boxHeight
        );
        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f 3.5 %.1f re f\n",
            self::COLOR_REVISOR,
            self::PAGE_LEFT,
            $bottomY,
            $boxHeight
        );

        $this->drawTextAt(
            50.0,
            $topY - 13.0,
            Translator::trans('pdf.procurement.seal.hash_line', ['hash' => $sealHash]),
            8.0,
            true,
            self::COLOR_TEXT_MAIN
        );
        $this->drawTextAt(
            50.0,
            $topY - 26.0,
            Translator::trans('pdf.procurement.seal.generated_line', ['date' => $this->formatUtcDateTime($this->clock->now(), true)]),
            8.0,
            false,
            self::COLOR_TEXT_MUTED
        );

        $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
        $this->cursorY = $bottomY - 6.0;
    }

    /**
     * Zeichnet ein rechtsbündiges Status-Badge (Pill) nach docs/gui_guidelines.md Kap. 5.5.
     */
    private function drawBadgeRight(
        string $label,
        float $rightEdgeX,
        float $baselineY,
        string $bgColor,
        string $textColor
    ): void {
        $cleanLabel = $this->truncate($label, 32);
        $textWidth  = $this->estimateTextWidth($cleanLabel, 7.5, true);
        $padX       = 6.0;
        $badgeW     = $textWidth + ($padX * 2.0);
        $badgeH     = 13.0;
        $badgeX     = $rightEdgeX - $badgeW;
        $badgeY     = $baselineY - 3.5;

        $this->currentStream .= sprintf(
            "%s rg %.1f %.1f %.1f %.1f re f\n",
            $bgColor,
            $badgeX,
            $badgeY,
            $badgeW,
            $badgeH
        );
        $this->drawTextAt($badgeX + $padX, $baselineY, $cleanLabel, 7.5, true, $textColor);
    }

    /**
     * @return array{0: string, 1: string} [bgColor, textColor]
     */
    private function resolveStatusColors(ProcurementStatus $status): array
    {
        return match ($status) {
            ProcurementStatus::APPROVED,
            ProcurementStatus::COMPLETED                => [self::COLOR_SUCCESS_SOFT, self::COLOR_SUCCESS_DARK],
            ProcurementStatus::APPROVED_WITH_CONDITIONS,
            ProcurementStatus::CLARIFICATION_NEEDED     => [self::COLOR_WARNING_SOFT, self::COLOR_WARNING_DARK],
            ProcurementStatus::REJECTED,
            ProcurementStatus::CANCELLED                => [self::COLOR_DANGER_SOFT, self::COLOR_DANGER_DARK],
            default                                     => [self::COLOR_PRIMARY_SOFT, self::COLOR_PRIMARY_DARK],
        };
    }

    /**
     * @return array{0: string, 1: string, 2: string} [accentColor, badgeBg, badgeFg]
     */
    private function resolveGateStatusColors(ProcurementGateStatus $status): array
    {
        return match ($status) {
            ProcurementGateStatus::APPROVED                 => [self::COLOR_SUCCESS, self::COLOR_SUCCESS_SOFT, self::COLOR_SUCCESS_DARK],
            ProcurementGateStatus::APPROVED_WITH_CONDITIONS => [self::COLOR_WARNING, self::COLOR_WARNING_SOFT, self::COLOR_WARNING_DARK],
            ProcurementGateStatus::REJECTED                 => [self::COLOR_DANGER, self::COLOR_DANGER_SOFT, self::COLOR_DANGER_DARK],
            ProcurementGateStatus::PENDING,
            ProcurementGateStatus::IN_PROGRESS,
            ProcurementGateStatus::CLARIFICATION_REQUESTED  => [self::COLOR_PRIMARY, self::COLOR_PRIMARY_SOFT, self::COLOR_PRIMARY_DARK],
            default                                         => [self::COLOR_TEXT_MUTED, self::COLOR_BG_SURFACE, self::COLOR_TEXT_MUTED],
        };
    }

    /**
     * Zeichnet einen Aufzählungs- oder Detailpunkt mit hängendem Einzug (Hanging Indent)
     * für Folgezeilen, damit lange Zeilen sauber unter dem Text statt unter dem Bullet umbrechen.
     */
    private function drawWrappedBullet(
        string $text,
        float $firstLineX,
        float $continuationX,
        float $fontSize,
        bool $bold,
        string $rgbColor,
        ?AppProcurementRequest $request = null
    ): void {
        $req = $request ?? $this->activeRequest;
        $firstWidth = max(120.0, (self::PAGE_RIGHT - 6.0) - $firstLineX);
        $contWidth  = max(120.0, (self::PAGE_RIGHT - 6.0) - $continuationX);

        $lines = $this->wrapTextWithHangingIndent($text, $firstWidth, $contWidth, $fontSize, $bold);
        $lineStep = $fontSize + 2.8;

        foreach ($lines as $idx => $line) {
            if ($req !== null) {
                $this->ensureSpace($lineStep + 2.0, $req);
            }
            $x = $idx === 0 ? $firstLineX : $continuationX;
            $this->drawTextAt($x, $this->cursorY - $fontSize, $line, $fontSize, $bold, $rgbColor);
            $this->cursorY -= $lineStep;
        }
    }

    private function drawHorizontalRule(
        float $x1,
        float $x2,
        string $rgbStroke = self::COLOR_BORDER,
        float $lineWidth = 0.5,
        ?float $y = null
    ): void {
        $lineY = $y ?? $this->cursorY;
        $this->currentStream .= sprintf(
            "%s RG %.2f w %.1f %.1f m %.1f %.1f l S\n",
            $rgbStroke,
            $lineWidth,
            $x1,
            $lineY,
            $x2,
            $lineY
        );
    }

    /**
     * Normalisiert skalare Werte, Booleans und Array-/Mehrfachauswahlen für die Anzeige.
     *
     * @param array<string, string> $optionsMap
     */
    private function normalizeFieldDisplayValue(mixed $value, array $optionsMap = []): string
    {
        if (is_array($value)) {
            $mapped = [];
            foreach ($value as $item) {
                $itemStr = is_scalar($item) ? (string) $item : (string) json_encode($item, JSON_UNESCAPED_UNICODE);
                $mapped[] = $optionsMap[$itemStr] ?? $itemStr;
            }
            return $mapped !== [] ? implode(', ', $mapped) : '–';
        }

        $valStr = is_scalar($value) ? trim((string) $value) : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($valStr === '') {
            return '–';
        }
        if (isset($optionsMap[$valStr])) {
            return $optionsMap[$valStr];
        }
        if ($valStr === 'yes' || $valStr === 'true' || $valStr === '1') {
            return Translator::trans('pdf.procurement.values.yes');
        }
        if ($valStr === 'no' || $valStr === 'false' || $valStr === '0') {
            return Translator::trans('pdf.procurement.values.no');
        }

        return $valStr;
    }

    private function resolveAssigneeLookups(): void
    {
        if ($this->pdo === null) {
            return;
        }

        // Jede Lookup-Tabelle wird isoliert geladen, damit fehlende optionale Tabellen keine anderen Lookups abbrechen (ARCH-03).
        if (empty($this->assigneeLookups['service_centers'])) {
            try {
                $stmt = $this->pdo->query("SELECT `id`, `name` FROM `service_centers`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $this->assigneeLookups['service_centers'][(int) $row['id']] = (string) $row['name'];
                    }
                }
            } catch (Throwable) {
                // Optionale Tabelle in isolierten Test-Fixtures tolerieren
            }
        }

        if (empty($this->assigneeLookups['positions'])) {
            try {
                $stmt = $this->pdo->query("SELECT `id`, `name`, `code`, `department` FROM `org_positions`");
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
            } catch (Throwable) {
                // Optionale IRM-Tabelle in isolierten Test-Fixtures tolerieren
            }
        }

        if (empty($this->assigneeLookups['roles'])) {
            try {
                $stmt = $this->pdo->query("SELECT `slug`, `name` FROM `roles`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $this->assigneeLookups['roles'][(string) $row['slug']] = (string) $row['name'];
                    }
                }
            } catch (Throwable) {
                // Fallback auf Übersetzungsschlüssel
            }
        }

        if (empty($this->assigneeLookups['users'])) {
            try {
                $stmt = $this->pdo->query("SELECT `id`, `first_name`, `last_name` FROM `users`");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $fn = trim((string) ($row['first_name'] ?? ''));
                        $ln = trim((string) ($row['last_name'] ?? ''));
                        $name = trim($fn . ' ' . $ln);
                        $this->assigneeLookups['users'][(int) $row['id']] = $name !== ''
                            ? $name
                            : Translator::trans('pdf.procurement.values.user_fallback', ['id' => (int) $row['id']]);
                    }
                }
            } catch (Throwable) {
                // Fallback auf Benutzer-ID
            }
        }
    }

    private function formatAssigneeLabel(AppProcurementGateInstance $gate): string
    {
        $type = $gate->assigneeType;
        $val  = $gate->assigneeValue;

        if ($type === 'role') {
            $roleKey = 'pdf.procurement.assignees.roles.' . $val;
            $roleName = $this->assigneeLookups['roles'][$val]
                ?? (Translator::has($roleKey) ? Translator::trans($roleKey) : ucfirst($val));
            return Translator::trans('pdf.procurement.assignees.role_prefix', ['name' => $roleName]);
        }

        if ($type === 'service_center') {
            $name = $this->assigneeLookups['service_centers'][(int) $val] ?? null;
            return Translator::trans('pdf.procurement.assignees.service_center_prefix', ['name' => $name ?? ('#' . $val)]);
        }

        if ($type === 'service_center_lead') {
            $name = $this->assigneeLookups['service_centers'][(int) $val] ?? null;
            return Translator::trans('pdf.procurement.assignees.service_center_lead_prefix', ['name' => $name ?? ('#' . $val)]);
        }

        if ($type === 'position') {
            $title = $this->assigneeLookups['positions'][(int) $val] ?? null;
            return Translator::trans('pdf.procurement.assignees.position_prefix', ['name' => $title ?? ('#' . $val)]);
        }

        if ($type === 'user') {
            $name = $this->assigneeLookups['users'][(int) $val] ?? null;
            return Translator::trans('pdf.procurement.assignees.user_prefix', ['name' => $name ?? ('#' . $val)]);
        }

        if ($type === 'requester') {
            $name = $this->assigneeLookups['users'][(int) $val] ?? null;
            return $name
                ? Translator::trans('pdf.procurement.assignees.requester_named', ['name' => $name])
                : Translator::trans('pdf.procurement.assignees.requester');
        }

        if ($type === 'business_owner') {
            return Translator::trans('pdf.procurement.assignees.business_owner');
        }

        if ($type === 'functional_admin') {
            return Translator::trans('pdf.procurement.assignees.functional_admin');
        }

        if ($type === 'technical_owner') {
            return Translator::trans('pdf.procurement.assignees.technical_owner');
        }

        return ucfirst($type) . ': ' . $val;
    }

    private function drawParagraph(string $text, bool $bold = false, ?AppProcurementRequest $request = null): void
    {
        $req = $request ?? $this->activeRequest;
        $lines = $this->wrapTextToWidth($text, 502.0, 8.5, $bold);
        foreach ($lines as $line) {
            if ($req !== null) {
                $this->ensureSpace(13.0, $req);
            }
            $this->drawTextAt(46.0, $this->cursorY - 9.0, $line, 8.5, $bold, self::COLOR_TEXT_MAIN);
            $this->cursorY -= 11.5;
        }
    }

    // =========================================================================
    // 4. Low-Level PDF-1.4-Textkodierung, Glyphen-Breitenberechnung & Wortumbruch
    // =========================================================================

    private function drawTextAt(
        float $x,
        float $y,
        string $text,
        float $fontSize = 9.0,
        bool $bold = false,
        string $rgbColor = self::COLOR_TEXT_MAIN,
        bool $monospace = false
    ): void {
        $fontRef = $monospace ? '/F3' : ($bold ? '/F2' : '/F1');
        $encoded = $this->encodePdfText($text);
        $this->currentStream .= sprintf("BT %s rg %s %.1f Tf %.1f %.1f Td (%s) Tj ET\n", $rgbColor, $fontRef, $fontSize, $x, $y, $encoded);
    }

    private function formatUtcDateTime(DateTimeImmutable $utcDate, bool $withSeconds = false): string
    {
        $manifest = LocaleContext::manifest();
        $pattern  = $withSeconds ? $manifest->datetimeSecondsFormat : $manifest->datetimeFormat;
        return $utcDate->setTimezone($this->utc)->format($pattern) . ' UTC';
    }

    private function encodePdfText(string $text): string
    {
        $converted = $this->convertUtf8ToWinAnsi($text);
        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', ' ', ' '],
            $converted
        );
    }

    /**
     * Konvertiert UTF-8 deterministisch nach Windows-1252 (WinAnsiEncoding für PDF Standard-Fonts
     * Helvetica/Courier, F-074 §5.2). Normalisiert Unicode-Leerzeichen (NBSP/Narrow NBSP aus ext-intl)
     * sowie lateinische Sonderzeichen außerhalb von CP1252 (z. B. Polnisch, Tschechisch, Türkisch)
     * plattformunabhängig vor der WinAnsi-Kodierung, damit auch musl/Alpine-Container ohne
     * vollständige glibc-Transliteration saubere PDF-Streams erzeugen.
     */
    private function convertUtf8ToWinAnsi(string $text): string
    {
        // 1. Unicode-Leerzeichen (ext-intl NumberFormatter) und Steuerzeichen außerhalb WinAnsi normalisieren
        $normalized = strtr($text, [
            "\u{00A0}" => ' ',
            "\u{202F}" => ' ',
            "\u{2009}" => ' ',
            "\u{2007}" => ' ',
            "\u{2010}" => '-',
            "\u{2011}" => '-',
            "\u{2192}" => '->',
            "\u{2190}" => '<-',
            "\u{2264}" => '<=',
            "\u{2265}" => '>=',
            "\u{2260}" => '!=',
            // Lateinische Sonderzeichen außerhalb CP1252 (Latin Extended-A/B für künftige Sprachpakete)
            'Ą' => 'A', 'ą' => 'a', 'Ć' => 'C', 'ć' => 'c', 'Ę' => 'E', 'ę' => 'e',
            'Ł' => 'L', 'ł' => 'l', 'Ń' => 'N', 'ń' => 'n', 'Ś' => 'S', 'ś' => 's',
            'Ź' => 'Z', 'ź' => 'z', 'Ż' => 'Z', 'ż' => 'z',
            'Č' => 'C', 'č' => 'c', 'Ď' => 'D', 'ď' => 'd', 'Ě' => 'E', 'ě' => 'e',
            'Ň' => 'N', 'ň' => 'n', 'Ř' => 'R', 'ř' => 'r', 'Ť' => 'T', 'ť' => 't',
            'Ů' => 'U', 'ů' => 'u', 'Ő' => 'O', 'ő' => 'o', 'Ű' => 'U', 'ű' => 'u',
            'Ă' => 'A', 'ă' => 'a', 'Ș' => 'S', 'ș' => 's', 'Ț' => 'T', 'ț' => 't',
            'Ş' => 'S', 'ş' => 's', 'Ţ' => 'T', 'ţ' => 't', 'Ğ' => 'G', 'ğ' => 'g',
            'İ' => 'I', 'ı' => 'i', 'Đ' => 'D', 'đ' => 'd', 'Ē' => 'E', 'ē' => 'e',
            'Ī' => 'I', 'ī' => 'i', 'Ō' => 'O', 'ō' => 'o', 'Ū' => 'U', 'ū' => 'u',
            'Ā' => 'A', 'ā' => 'a', 'Ģ' => 'G', 'ģ' => 'g', 'Ķ' => 'K', 'ķ' => 'k',
            'Ļ' => 'L', 'ļ' => 'l', 'Ņ' => 'N', 'ņ' => 'n',
        ]);

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $normalized);
            if ($converted !== false) {
                return $converted;
            }
        }

        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($normalized, 'Windows-1252', 'UTF-8');
            if (is_string($converted)) {
                return $converted;
            }
        }

        return $normalized;
    }

    /**
     * Berechnet die ungefähre Textbreite in PDF-Punkten (pt) für Helvetica / Helvetica-Bold
     * unter Berücksichtigung von Zeichenbreiten (schmale vs. breite Glyphen).
     */
    private function estimateTextWidth(string $text, float $fontSize, bool $bold = false): float
    {
        $str = $this->convertUtf8ToWinAnsi($text);
        $len = strlen($str);
        if ($len === 0) {
            return 0.0;
        }

        $units = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            $units += match ($ch) {
                'i', 'l', 'I', '.', ',', ':', ';', '!', '|', '\'', ' ' => 0.28,
                'f', 'j', 'r', 't', '(', ')', '[', ']', '-'             => 0.35,
                'm', 'w', 'M', 'W', '@', '%'                            => 0.78,
                default => (ctype_upper($ch) ? 0.64 : 0.52),
            };
        }

        $weightFactor = $bold ? 1.06 : 1.0;
        return $units * $fontSize * $weightFactor;
    }

    private function calculateRightAlignedX(string $text, float $fontSize, bool $bold, float $rightEdgeX): float
    {
        return $rightEdgeX - $this->estimateTextWidth($text, $fontSize, $bold);
    }

    /**
     * Bricht einen Text pixel-/punktgenau auf die verfügbare Breite ($maxWidthPt) um.
     * Unterstützt mehrzeilige Absätze (\n) sowie das saubere Trennen überlanger Einzelwörter
     * (z. B. lange Dateinamen, URLs, SHA-256-Hashes oder Komposita).
     *
     * @return list<string>
     */
    private function wrapTextToWidth(string $text, float $maxWidthPt, float $fontSize = 8.5, bool $bold = false): array
    {
        return $this->wrapTextWithHangingIndent($text, $maxWidthPt, $maxWidthPt, $fontSize, $bold);
    }

    /**
     * Bricht einen Text mit unterschiedlicher Breite für die erste Zeile und Folgezeilen um.
     *
     * @return list<string>
     */
    private function wrapTextWithHangingIndent(
        string $text,
        float $firstLineWidthPt,
        float $continuationWidthPt,
        float $fontSize = 8.5,
        bool $bold = false
    ): array {
        $normalized = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], trim($text));
        if ($normalized === '') {
            return ['–'];
        }

        $paragraphs = explode("\n", $normalized);
        $lines = [];

        foreach ($paragraphs as $pIdx => $paragraph) {
            $pTrimmed = trim($paragraph);
            if ($pTrimmed === '') {
                if ($pIdx > 0 && $lines !== []) {
                    $lines[] = '';
                }
                continue;
            }

            // Zusammengehörige Zeitstempel ("02.11.2026 10:15 UTC" oder "2026-11-02 10:15 UTC") und
            // Statuspfeile ("draft -> in_review") vor dem Wortumbruch mit geschützten Leerzeichen verbinden.
            $statusPrefixPattern = preg_quote(Translator::trans('pdf.procurement.audit.status_change_prefix'), '/');
            $protected = (string) preg_replace(
                [
                    '/(\b(?:\d{2}\.\d{2}\.\d{4}|\d{4}-\d{2}-\d{2}))\s+(\d{2}:\d{2}(?::\d{2})?)\s+(UTC|Uhr\b)/u',
                    '/(' . $statusPrefixPattern . ')\s+(\S+)\s+(->)\s+(\S+)/u',
                ],
                [
                    "$1\x07$2\x07$3",
                    "$1\x07$2\x07$3\x07$4",
                ],
                $pTrimmed
            );

            $rawWords = preg_split('/\s+/u', $protected) ?: [$protected];
            $words = array_map(static fn(string $w): string => str_replace("\x07", ' ', $w), $rawWords);
            $currentLine = '';

            foreach ($words as $word) {
                $targetWidth = ($lines === []) ? $firstLineWidthPt : $continuationWidthPt;

                // Falls ein einzelnes Wort bereits breiter als die gesamte Spalte ist, hart umbrechen
                if ($this->estimateTextWidth($word, $fontSize, $bold) > $targetWidth) {
                    if ($currentLine !== '') {
                        $lines[] = $currentLine;
                        $currentLine = '';
                        $targetWidth = $continuationWidthPt;
                    }
                    $chunks = $this->splitOverlongWord($word, $targetWidth, $fontSize, $bold);
                    $lastIdx = count($chunks) - 1;
                    foreach ($chunks as $cIdx => $chunk) {
                        if ($cIdx < $lastIdx) {
                            $lines[] = $chunk;
                        } else {
                            $currentLine = $chunk;
                        }
                    }
                    continue;
                }

                $candidate = $currentLine === '' ? $word : ($currentLine . ' ' . $word);
                if ($this->estimateTextWidth($candidate, $fontSize, $bold) <= $targetWidth) {
                    $currentLine = $candidate;
                } else {
                    if ($currentLine !== '') {
                        $lines[] = $currentLine;
                    }
                    $currentLine = $word;
                }
            }

            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }
        }

        return $lines !== [] ? $lines : ['–'];
    }

    /**
     * Trennt ein überlanges Einzelwort (z. B. URL, Dateiname, Hash) zeichenweise passend zur Spaltenbreite.
     *
     * @return list<string>
     */
    private function splitOverlongWord(string $word, float $maxWidthPt, float $fontSize, bool $bold): array
    {
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false || $chars === []) {
            return [$word];
        }

        $parts = [];
        $current = '';
        foreach ($chars as $ch) {
            $candidate = $current . $ch;
            if ($current !== '' && $this->estimateTextWidth($candidate, $fontSize, $bold) > $maxWidthPt) {
                $parts[] = $current;
                $current = $ch;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts !== [] ? $parts : [$word];
    }

    /**
     * Abwärtskompatibler Wrapper für zeichenbasierten Umbruch auf Basis von Punktbreiten.
     *
     * @return list<string>
     */
    private function wrapText(string $text, int $maxChars): array
    {
        $widthPt = max(110.0, min(504.0, $maxChars * 5.35));
        return $this->wrapTextToWidth($text, $widthPt, 8.5, false);
    }

    private function truncate(string $text, int $maxLen): string
    {
        $text = trim(str_replace(["\r", "\n"], ' ', $text));
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($text, 'UTF-8') <= $maxLen) {
                return $text;
            }
            return mb_substr($text, 0, $maxLen - 1, 'UTF-8') . '...';
        }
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
        $this->ensureSpace(50.0, $request);
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_9_title'), $request);

        if ($auditLogs === []) {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.audit_logs'), false, $request);
            $this->addVerticalSpace(8);
            return;
        }

        foreach ($auditLogs as $log) {
            $dtStr = $this->formatUtcDateTime($log->createdAt);
            $actor = $log->actorFullName ?: ($log->actorUsername ?: ($log->actorUserId
                ? Translator::trans('pdf.procurement.values.user_fallback', ['id' => $log->actorUserId])
                : Translator::trans('pdf.procurement.values.system_actor')));

            $desc = $this->formatAuditActionDescription($log);
            $line = Translator::trans('pdf.procurement.audit.line', [
                'date'        => $dtStr,
                'description' => $desc,
                'actor'       => $actor,
            ]);
            $this->drawWrappedBullet($line, 46.0, 56.0, 8.3, false, self::COLOR_TEXT_MAIN, $request);
        }
        $this->addVerticalSpace(8);
    }

    private function formatAuditActionDescription(AuditLog $log): string
    {
        $action    = $log->action;
        $oldStatus = $log->oldValues['status'] ?? null;
        $newStatus = $log->newValues['status'] ?? null;

        if ($oldStatus !== null && $newStatus !== null && $oldStatus !== $newStatus) {
            return Translator::trans('pdf.procurement.audit.status_change', [
                'old' => (string) $oldStatus,
                'new' => (string) $newStatus,
            ]);
        }

        return match ($action) {
            'procurement.submitted' => $newStatus
                ? Translator::trans('pdf.procurement.audit.submitted_with_status', ['status' => (string) $newStatus])
                : Translator::trans('pdf.procurement.audit.submitted'),
            'procurement.transition.executed'      => Translator::trans('pdf.procurement.audit.transition_executed'),
            'procurement.gate.decided'             => Translator::trans('pdf.procurement.audit.gate_decided'),
            'procurement.reopened'                 => Translator::trans('pdf.procurement.audit.reopened'),
            'procurement.clarification.requested'  => Translator::trans('pdf.procurement.audit.clarification_requested'),
            'procurement.clarification.answered'   => Translator::trans('pdf.procurement.audit.clarification_answered'),
            'procurement.adhoc_gate.added'         => Translator::trans('pdf.procurement.audit.adhoc_gate_added'),
            'procurement.test_case.created'        => Translator::trans('pdf.procurement.audit.test_case_created'),
            'procurement.test_case.executed'       => Translator::trans('pdf.procurement.audit.test_case_executed'),
            'procurement.email.sent'               => !empty($log->newValues['to_email'])
                ? Translator::trans('pdf.procurement.audit.email_sent_to', ['email' => (string) $log->newValues['to_email']])
                : Translator::trans('pdf.procurement.audit.email_sent'),
            'procurement.email.received'           => !empty($log->newValues['from_email'])
                ? Translator::trans('pdf.procurement.audit.email_received_from', ['email' => (string) $log->newValues['from_email']])
                : Translator::trans('pdf.procurement.audit.email_received'),
            'procurement.sla.vendor_pause_started' => Translator::trans('pdf.procurement.audit.vendor_pause_started'),
            'procurement.sla.vendor_pause_resumed' => Translator::trans('pdf.procurement.audit.vendor_pause_resumed'),
            'procurement.vendor_contact.updated'   => Translator::trans('pdf.procurement.audit.vendor_contact_updated'),
            default                                => Translator::trans('pdf.procurement.audit.default_event', ['action' => $action]),
        };
    }

    /**
     * Kompakte Übersichtstabelle der E-Mail-Korrespondenz (Metadaten ohne Volltexte, F-072).
     *
     * @param list<AppProcurementEmail> $emails
     * @param list<AppProcurementAttachment> $attachments
     */
    private function drawEmailCorrespondenceSection(array $emails, array $attachments, AppProcurementRequest $request): void
    {
        $this->ensureSpace(65.0, $request);
        $this->drawSectionHeading(Translator::trans('pdf.procurement.section_10_title'), $request);

        if ($emails === []) {
            $this->drawParagraph(Translator::trans('pdf.procurement.empty.emails'), false, $request);
            $this->addVerticalSpace(8);
            return;
        }

        $attCountsByEmailId = [];
        foreach ($attachments as $att) {
            if ($att->procurementEmailId !== null) {
                $attCountsByEmailId[$att->procurementEmailId] = ($attCountsByEmailId[$att->procurementEmailId] ?? 0) + 1;
            }
        }

        // Tabellenkopf (Spaltenbreiten innerhalb PAGE_LEFT=40 .. PAGE_RIGHT=555 = 515pt)
        $cols = [
            ['x' => 42.0,  'w' => 76.0,  'label' => Translator::trans('pdf.procurement.emails.col_date')],
            ['x' => 118.0, 'w' => 56.0,  'label' => Translator::trans('pdf.procurement.emails.col_direction')],
            ['x' => 174.0, 'w' => 126.0, 'label' => Translator::trans('pdf.procurement.emails.col_party')],
            ['x' => 300.0, 'w' => 145.0, 'label' => Translator::trans('pdf.procurement.emails.col_subject')],
            ['x' => 445.0, 'w' => 72.0,  'label' => Translator::trans('pdf.procurement.emails.col_gate')],
            ['x' => 517.0, 'w' => 36.0,  'label' => Translator::trans('pdf.procurement.emails.col_attachments')],
        ];

        $drawHeader = function () use ($cols): void {
            $headerY = $this->cursorY;
            $this->currentStream .= sprintf("%s rg %.1f %.1f %.1f %.1f re f\n", self::COLOR_BG_BODY, self::PAGE_LEFT, $headerY - 14.0, self::CONTENT_WIDTH, 16.0);
            $this->currentStream .= sprintf("%s RG 0.5 w %.1f %.1f m %.1f %.1f l S\n", self::COLOR_BORDER_DARK, self::PAGE_LEFT, $headerY - 14.0, self::PAGE_RIGHT, $headerY - 14.0);
            $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
            foreach ($cols as $c) {
                $this->currentStream .= sprintf("BT /F2 7.5 Tf %.1f %.1f Td (%s) Tj ET\n", $c['x'], $headerY - 10.0, $this->encodePdfText($c['label']));
            }
            $this->cursorY -= 16.0;
        };

        $drawHeader();

        $manifest = LocaleContext::manifest();
        foreach ($emails as $idx => $em) {
            if ($this->cursorY < self::PAGE_BOTTOM_LIMIT + 26.0) {
                $this->startNewPage($request);
                $drawHeader();
            }

            $rowHeight = 16.0;
            $rowTop    = $this->cursorY;
            if ($idx % 2 === 1) {
                $this->currentStream .= sprintf("%s rg %.1f %.1f %.1f %.1f re f\n", self::COLOR_BG_SUBTLE, self::PAGE_LEFT, $rowTop - $rowHeight, self::CONTENT_WIDTH, $rowHeight);
            }

            $dtStr = $em->createdAt->setTimezone($this->utc)->format($manifest->datetimeFormat);
            if ($em->direction === EmailDirection::INBOUND) {
                $dirLabel = Translator::trans('pdf.procurement.emails.dir_inbound');
            } else {
                $dirLabel = match ($em->actionType) {
                    'reply'   => Translator::trans('pdf.procurement.emails.dir_reply'),
                    'forward' => Translator::trans('pdf.procurement.emails.dir_forward'),
                    default   => Translator::trans('pdf.procurement.emails.dir_outbound'),
                };
            }
            $party = $em->direction === EmailDirection::INBOUND
                ? Translator::trans('pdf.procurement.emails.party_from', ['email' => $em->fromEmail])
                : Translator::trans('pdf.procurement.emails.party_to', ['email' => $em->toEmail]);
            $gateStr  = $em->gateTitle ?? '–';
            $attCount = (string) ($attCountsByEmailId[$em->id] ?? 0);

            $displaySubject = trim((string) str_ireplace('[' . $request->requestNumber . ']', '', $em->subject));
            if ($displaySubject === '') {
                $displaySubject = $em->subject;
            }

            $values = [
                $this->truncate($dtStr, 16),
                $this->truncate($dirLabel, 13),
                $this->truncate($party, 30),
                $this->truncate($displaySubject, 36),
                $this->truncate($gateStr, 16),
                $attCount,
            ];

            $this->currentStream .= self::COLOR_TEXT_MAIN . " rg\n";
            foreach ($cols as $cIdx => $c) {
                $this->currentStream .= sprintf(
                    "BT /F1 7.3 Tf %.1f %.1f Td (%s) Tj ET\n",
                    $c['x'],
                    $rowTop - 11.0,
                    $this->encodePdfText($values[$cIdx])
                );
            }
            $this->currentStream .= sprintf("%s RG 0.3 w %.1f %.1f m %.1f %.1f l S\n", self::COLOR_BORDER, self::PAGE_LEFT, $rowTop - $rowHeight, self::PAGE_RIGHT, $rowTop - $rowHeight);
            $this->cursorY -= $rowHeight;
        }

        $this->addVerticalSpace(10);
    }

    private function compilePdfDocument(string $title, string $requestNumber): string
    {
        $totalPages = max(1, count($this->pages));
        $objects = [];

        // Obj 1: Catalog, Obj 2: Pages, Obj 3: Font Regular, Obj 4: Font Bold, Obj 5: Font Monospace
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";

        $kidsRefs = [];
        $nextObjId = 6;

        foreach ($this->pages as $idx => $pageContent) {
            $pageNum = $idx + 1;
            // Fußzeile im Stil von docs/gui_guidelines.md (--text-muted, --border-color)
            $footerStream = sprintf("%s RG 0.5 w %.1f 42.0 m %.1f 42.0 l S\n", self::COLOR_BORDER_DARK, self::PAGE_LEFT, self::PAGE_RIGHT);
            $footerStream .= self::COLOR_TEXT_MUTED . " rg\n";
            $footerLeftRaw = str_replace('{request_number}', $requestNumber, $this->currentFooterTemplate);
            $footerLeft = $this->encodePdfText($this->truncate($footerLeftRaw, 85));
            $footerRightRaw = Translator::trans('pdf.procurement.footer_page', [
                'page'  => $pageNum,
                'total' => $totalPages,
            ]);
            $footerRight = $this->encodePdfText($footerRightRaw);
            $footerRightX = max(440.0, $this->calculateRightAlignedX($footerRightRaw, 8.0, true, self::PAGE_RIGHT - 6.0));
            $footerStream .= sprintf("BT /F1 8.0 Tf 46.0 30.0 Td (%s) Tj ET\n", $footerLeft);
            $footerStream .= sprintf("BT /F2 8.0 Tf %.1f 30.0 Td (%s) Tj ET\n", $footerRightX, $footerRight);

            $fullStream = $pageContent . $footerStream;
            $contentObjId = $nextObjId++;
            $pageObjId    = $nextObjId++;

            $objects[$contentObjId] = "<< /Length " . strlen($fullStream) . " >>\nstream\n" . $fullStream . "endstream";
            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents {$contentObjId} 0 R >>";
            $kidsRefs[] = "{$pageObjId} 0 R";
        }

        $objects[2] = "<< /Type /Pages /Kids [ " . implode(' ', $kidsRefs) . " ] /Count {$totalPages} >>";

        $infoObjId = $nextObjId++;
        $brandName = BrandingService::resolveCurrentAppName();
        $encodedTitle = $this->encodePdfText($title . ' - ' . $requestNumber);
        $encodedCreator = $this->encodePdfText($brandName . ' IT-Governance');
        $encodedProducer = $this->encodePdfText($brandName . ' Native PDF Engine');
        $objects[$infoObjId] = "<< /Title ({$encodedTitle}) /Creator ({$encodedCreator}) /Producer ({$encodedProducer}) >>";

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
