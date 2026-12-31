<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\AppProcurementAccessService;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AppProcurementBlueprintService;
use App\Services\ProcurementDocumentExtractorService;
use PDO;
use Throwable;

final readonly class AppProcurementApiController
{
    private const MAX_INLINE_TEXT_BYTES = 200000;
    private const MAX_DOC_NAME_LENGTH   = 180;

    private AppProcurementRepository $procurementRepository;
    private AppProcurementGateRepository $gateRepository;
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementAiAssistantService $aiAssistantService;
    private ProcurementDocumentExtractorService $extractorService;
    private AppProcurementAccessService $accessService;
    private ?ServiceCenterRepository $serviceCenterRepository;

    public function __construct(
        ?AppProcurementRepository $procurementRepository = null,
        ?AppProcurementGateRepository $gateRepository = null,
        ?AppProcurementBlueprintService $blueprintService = null,
        ?AppProcurementAiAssistantService $aiAssistantService = null,
        ?ProcurementDocumentExtractorService $extractorService = null,
        ?AppProcurementAccessService $accessService = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new class extends PDO { public function __construct() {} };
        }

        $this->procurementRepository   = $procurementRepository ?? new AppProcurementRepository($pdo);
        $this->gateRepository          = $gateRepository ?? new AppProcurementGateRepository($pdo);
        $this->blueprintService        = $blueprintService ?? new AppProcurementBlueprintService($pdo);
        $this->aiAssistantService      = $aiAssistantService ?? new AppProcurementAiAssistantService($pdo);
        $this->extractorService        = $extractorService ?? new ProcurementDocumentExtractorService();
        $this->accessService           = $accessService ?? new AppProcurementAccessService($pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);
    }

    /**
     * GET /api/app-procurement/duplicate-check?q=...
     * Prüft live beim Eintippen des Anwendungsnamens auf Dubletten in CMDB und laufenden Beschaffungen.
     */
    public function duplicateCheck(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            Response::json([
                'success' => true,
                'data'    => ['cmdb_matches' => [], 'procurement_matches' => []],
                'error'   => null,
            ]);
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $allowedCenterIds = null;
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasGlobalView = $roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all');
        if (!$hasGlobalView && $this->serviceCenterRepository !== null) {
            try {
                $allowedCenterIds = [];
                foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
                    if (!$sc->isConfidential || ($userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId))) {
                        $allowedCenterIds[] = $sc->id;
                    }
                }
            } catch (Throwable) {
                $allowedCenterIds = [];
            }
        }

        // SA-M12: CMDB-Treffer nur bei aktiviertem CMDB-Modul und cmdb.view; fremde Entwürfe nur für Manager/Revisor/Admin
        $canSearchCmdb = false;
        try {
            $modSvc = new \App\Services\ModuleManagementService();
            $canSearchCmdb = $modSvc->isEnabled(\App\Enums\SystemModule::CMDB)
                && ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('cmdb.view'));
        } catch (Throwable) {
            $canSearchCmdb = false;
        }
        $canViewAllDrafts = $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('procurement.manage')
            || Session::hasPermission('procurement.view_all');

        $matches = $this->procurementRepository->findSimilarApplications(
            query:                   $q,
            allowedServiceCenterIds: $allowedCenterIds,
            includeCmdb:             $canSearchCmdb,
            viewerUserId:            $userId > 0 ? $userId : null,
            canViewAllDrafts:        $canViewAllDrafts,
        );
        Response::json([
            'success' => true,
            'data'    => $matches,
            'error'   => null,
        ]);
    }

    /**
     * POST /api/app-procurement/ai/prefill-intake
     * Wertet hochgeladene Herstellerunterlagen (oder eingefügten Text) beim Erstantrag per KI aus
     * und liefert Vorbefüllungswerte für Stammdaten & Intake-Formularfelder.
     */
    public function aiPrefillIntake(Request $request): void
    {
        $this->enforceAiRateLimit($request);

        try {
            $blueprintId     = (int) $request->input('blueprint_id', 0);
            $serviceCenterId = (int) $request->input('service_center_id', 0);
            $inlineText      = trim((string) $request->input('document_text', ''));
            if (strlen($inlineText) > self::MAX_INLINE_TEXT_BYTES) {
                throw new ValidationException('Der eingefügte Dokumententext überschreitet das zulässige Zeichenlimit für die KI-Analyse.');
            }
            $rawDocName      = trim((string) $request->input('document_name', Translator::trans('procurement.messages.ai_default_doc_name')));
            $docName         = preg_replace('/[\x00-\x1F\x7F"<>]/', '', $rawDocName) ?? '';
            $docName         = trim(function_exists('mb_substr') ? mb_substr($docName, 0, self::MAX_DOC_NAME_LENGTH, 'UTF-8') : substr($docName, 0, self::MAX_DOC_NAME_LENGTH));
            if ($docName === '') {
                $docName = Translator::trans('procurement.messages.ai_default_doc_name');
            }

            $file = $request->file('vendor_document');
            if ($file !== null && $file->isValidUpload() && is_file($file->tmpPath)) {
                // SA-M18: Vorab-Größen-, Endungs- & MIME-Prüfung vor Text-Extraktion
                $maxVendorDocBytes = 10 * 1024 * 1024;
                $size = (int) (@filesize($file->tmpPath) ?: 0);
                if ($size <= 0 || $size > $maxVendorDocBytes) {
                    throw new ValidationException('Die hochgeladene Herstellerunterlage ist leer oder überschreitet das Limit von 10 MB.');
                }
                $uploadedName = $file->originalName !== '' ? basename($file->originalName) : $docName;
                $uploadedName = preg_replace('/[\x00-\x1F\x7F"<>]/', '', $uploadedName) ?? '';
                $docName = trim(function_exists('mb_substr') ? mb_substr($uploadedName, 0, self::MAX_DOC_NAME_LENGTH, 'UTF-8') : substr($uploadedName, 0, self::MAX_DOC_NAME_LENGTH)) ?: $docName;
                $ext = strtolower(pathinfo($docName, PATHINFO_EXTENSION));
                $allowedExts = ['pdf', 'txt', 'csv', 'md', 'json', 'xml', 'docx', 'xlsx', 'pptx', 'odt'];
                if ($ext !== '' && !in_array($ext, $allowedExts, true)) {
                    throw new ValidationException('Nicht unterstütztes Dateiformat für die KI-Dokumentenanalyse.');
                }
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = (string) ($finfo->file($file->tmpPath) ?: 'application/octet-stream');
                $allowedMimes = [
                    'application/pdf', 'text/plain', 'text/csv', 'text/markdown', 'text/xml', 'application/xml',
                    'application/json', 'application/zip',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'application/vnd.oasis.opendocument.text',
                ];
                if (!in_array($detectedMime, $allowedMimes, true)) {
                    throw new ValidationException('Nicht unterstützter MIME-Typ für die KI-Dokumentenanalyse.');
                }
                $extracted = $this->extractorService->extractFromFile(
                    $file->tmpPath,
                    $detectedMime,
                    $docName
                );
                if ($extracted['text'] !== '') {
                    $inlineText = ($inlineText !== '' ? $inlineText . "\n\n" : '') . $extracted['text'];
                    if (strlen($inlineText) > self::MAX_INLINE_TEXT_BYTES) {
                        $inlineText = function_exists('mb_strcut')
                            ? mb_strcut($inlineText, 0, self::MAX_INLINE_TEXT_BYTES, 'UTF-8')
                            : substr($inlineText, 0, self::MAX_INLINE_TEXT_BYTES);
                    }
                }
            }

            $intakeSchema = [];
            if ($blueprintId > 0) {
                try {
                    $bp = $this->blueprintService->getBlueprintById($blueprintId);
                    $intakeSchema = $bp->intakeFormSchema;
                    // Blueprint-Center hat stets Vorrang vor Client-Parameter (verhindert Center-AI-Policy-Bypass, MED-15)
                    if ($bp->defaultServiceCenterId !== null && $bp->defaultServiceCenterId > 0) {
                        $serviceCenterId = $bp->defaultServiceCenterId;
                    }
                } catch (Throwable) {
                    $intakeSchema = [];
                }
            }

            // SA-AUD-M11: Client- oder Blueprint-Service-Center gegen Zugriffsrechte des Akteurs autorisieren
            if ($serviceCenterId > 0) {
                $accessCtx = $this->accessService->buildContextFromSession();
                if (!$this->accessService->canSelectServiceCenterForRequest($serviceCenterId, $accessCtx)) {
                    throw new AuthorizationException('Keine Berechtigung für dieses Service-Center.', 403);
                }
            }

            // Session-Dateilock vor LLM-Netzwerkaufruf freigeben (F-123)
            Session::releaseLock();

            $result = $this->aiAssistantService->analyzeDocumentsForSchema(
                new AnalyzeProcurementDocumentsRequestDto(
                    procurementId:      null,
                    blueprintId:        $blueprintId > 0 ? $blueprintId : null,
                    gateInstanceId:     null,
                    targetContext:      'intake',
                    targetFormSchema:   $intakeSchema,
                    attachmentIds:      [],
                    inlineDocumentText: $inlineText,
                    inlineDocumentName: $docName,
                    serviceCenterId:    $serviceCenterId > 0 ? $serviceCenterId : null,
                )
            );

            Response::json([
                'success' => $result->success,
                'data'    => [
                    'suggested_fields'     => $result->suggestedFields,
                    'field_sources'        => $result->fieldSources,
                    'suggested_conditions' => $result->suggestedConditions,
                    'summary'              => $result->analysisSummary,
                    'model_used'           => $result->modelUsed,
                ],
                'error'   => $result->error,
            ], $result->success ? 200 : 422);
        } catch (AuthorizationException $e) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => $e->getMessage(),
            ], 403);
        } catch (ValidationException $e) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            error_log('[AppProcurementApiController::aiPrefillIntake] ' . $e->getMessage());
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => Translator::trans('errors.http.500_message'),
            ], 500);
        }
    }

    /**
     * POST /api/app-procurement/{id}/gates/{gateId}/ai-prefill
     * Wertet für ein spezifisches Fach-Gate (z. B. ISB mit TOMs, Datenschutz mit AVV, Einkauf mit Angebot)
     * die in der Akte hochgeladenen Herstellerunterlagen per KI aus.
     */
    public function aiPrefillGate(Request $request, string $id, string $gateId): void
    {
        $this->enforceAiRateLimit($request);

        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $proc   = $this->procurementRepository->findById($procId);
            $gate   = $this->gateRepository->findById($gId);
            if ($proc === null || $gate === null || $gate->procurementId !== $procId) {
                Response::json([
                    'success' => false,
                    'data'    => null,
                    'error'   => Translator::trans('procurement.messages.gate_not_found'),
                ], 404);
                return;
            }

            $accessCtx = $this->accessService->buildContextFromSession();
            $allGates  = $this->gateRepository->findByProcurementId($procId);
            $canUseGate = $this->accessService->isAuthorizedForGate($gate, $proc, $accessCtx)
                || $this->accessService->canOverrideGate($gate, $proc, $accessCtx);
            if (
                !$this->accessService->canViewProcurement($proc, $allGates, $accessCtx)
                || !$canUseGate
            ) {
                Response::json([
                    'success' => false,
                    'data'    => null,
                    'error'   => Translator::trans('procurement.messages.ai_gate_forbidden'),
                ], 403);
                return;
            }

            $selectedIdsRaw = $request->input('attachment_ids', []);
            $selectedIds = [];
            if (is_array($selectedIdsRaw)) {
                foreach ($selectedIdsRaw as $aid) {
                    if (is_numeric($aid)) {
                        $selectedIds[] = (int) $aid;
                    }
                }
            } elseif (is_string($selectedIdsRaw) && trim($selectedIdsRaw) !== '') {
                foreach (explode(',', $selectedIdsRaw) as $aid) {
                    if (is_numeric(trim($aid))) {
                        $selectedIds[] = (int) trim($aid);
                    }
                }
            }

            // Session-Dateilock vor LLM-Netzwerkaufruf freigeben (F-123)
            Session::releaseLock();

            $result = $this->aiAssistantService->analyzeDocumentsForSchema(
                new AnalyzeProcurementDocumentsRequestDto(
                    procurementId:    $procId,
                    blueprintId:      null,
                    gateInstanceId:   $gate->id,
                    targetContext:    'gate:' . $gate->gateKey . ' (' . $gate->gateTitle . ')',
                    targetFormSchema: $gate->formSchema,
                    attachmentIds:    $selectedIds,
                )
            );

            Response::json([
                'success' => $result->success,
                'data'    => [
                    'suggested_fields'     => $result->suggestedFields,
                    'field_sources'        => $result->fieldSources,
                    'suggested_conditions' => $result->suggestedConditions,
                    'summary'              => $result->analysisSummary,
                    'model_used'           => $result->modelUsed,
                    'used_attachment_ids'  => $result->usedAttachmentIds,
                ],
                'error'   => $result->error,
            ], $result->success ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[AppProcurementApiController::aiPrefillGate] ' . $e->getMessage());
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => Translator::trans('errors.http.500_message'),
            ], 500);
        }
    }

    private function enforceAiRateLimit(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $subjectKey = $userId > 0 ? 'u:' . $userId : 'ip:' . $request->ip();
        $limit = RateLimiter::attempt('ai_procurement', $subjectKey, maxAttempts: 20, windowSeconds: 300);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => Translator::trans('ai.errors.rate_limited'),
            ], 429);
        }
    }
}
