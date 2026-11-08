<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Procurement\AddProcurementCommentDto;
use App\DTOs\Procurement\AnswerClarificationDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\InsertAdhocGateDto;
use App\DTOs\Procurement\ReopenGateDto;
use App\DTOs\Procurement\RequestClarificationDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\SubmitGateVoteDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use PDO;
use Throwable;

final readonly class AppProcurementController
{
    private AppProcurementService $procurementService;
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementAiAssistantService $aiAssistantService;
    private AppProcurementPdfService $pdfService;
    private AppProcurementRepository $procurementRepository;
    private UserRepository $userRepository;
    private ServiceCenterRepository $serviceCenterRepository;

    public function __construct(
        ?AppProcurementService $procurementService = null,
        ?AppProcurementBlueprintService $blueprintService = null,
        ?AppProcurementAiAssistantService $aiAssistantService = null,
        ?AppProcurementPdfService $pdfService = null,
        ?AppProcurementRepository $procurementRepository = null,
        ?UserRepository $userRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new class extends PDO { public function __construct() {} };
        }

        $this->procurementService      = $procurementService ?? new AppProcurementService($pdo);
        $this->blueprintService        = $blueprintService ?? new AppProcurementBlueprintService($pdo);
        $this->aiAssistantService      = $aiAssistantService ?? new AppProcurementAiAssistantService($pdo);
        $this->pdfService              = $pdfService ?? new AppProcurementPdfService();
        $this->procurementRepository   = $procurementRepository ?? new AppProcurementRepository($pdo);
        $this->userRepository          = $userRepository ?? new UserRepository($pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);
    }

    public function index(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', ''));
        $search    = trim((string) $request->input('q', ''));
        $tab       = trim((string) $request->input('tab', 'all'));

        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $canViewAll = $roleSlug === 'admin'
            || Session::hasPermission('procurement.view.all')
            || Session::hasPermission('procurement.manage')
            || Session::hasPermission('procurement.gate.decide');

        $statusFilter = $statusRaw !== '' ? ProcurementStatus::tryFrom($statusRaw) : null;
        $requesterFilter = (!$canViewAll || $tab === 'mine') ? $userId : null;

        $requests = $this->procurementService->getAllRequests(
            $statusFilter,
            $search !== '' ? $search : null,
            $requesterFilter
        );

        View::render('procurement/index', [
            'pageTitle'        => 'Anwendungsbeschaffung & Software-Onboarding – ServiceAnker',
            'requests'         => $requests,
            'selectedStatus'   => $statusRaw,
            'searchQuery'      => $search,
            'activeTab'        => $tab,
            'statuses'         => ProcurementStatus::cases(),
            'canViewAll'       => $canViewAll,
            'canManageBlueprints' => $roleSlug === 'admin' || Session::hasPermission('procurement.blueprint.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $blueprints = $this->blueprintService->getAllBlueprints(true);
        $selectedBlueprintId = (int) $request->input('blueprint_id', 0);
        $activeBlueprint = null;

        if ($selectedBlueprintId > 0) {
            foreach ($blueprints as $bp) {
                if ($bp->id === $selectedBlueprintId) {
                    $activeBlueprint = $bp;
                    break;
                }
            }
        }
        if ($activeBlueprint === null && $blueprints !== []) {
            $activeBlueprint = $blueprints[0];
        }

        $users = $this->userRepository->findAllActive();
        $serviceCenters = $this->serviceCenterRepository->findAllActive();
        $aiAvailable = $this->aiAssistantService->isAiAnalysisAvailable($activeBlueprint?->defaultServiceCenterId);

        View::render('procurement/create', [
            'pageTitle'          => 'Neue Anwendungsbeschaffung starten – ServiceAnker',
            'blueprints'         => $blueprints,
            'activeBlueprint'    => $activeBlueprint,
            'deploymentModels'   => ApplicationDeploymentModel::cases(),
            'documentCategories' => ProcurementDocumentCategory::cases(),
            'users'              => $users,
            'serviceCenters'     => $serviceCenters,
            'aiAvailable'        => $aiAvailable,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $blueprintId  = (int) $request->input('blueprint_id', 0);
            $appName      = trim((string) $request->input('application_name', ''));
            $vendorName   = trim((string) $request->input('vendor_name', ''));
            $version      = trim((string) $request->input('target_version', '')) ?: null;
            $title        = trim((string) $request->input('title', ''));
            $deployStr    = (string) $request->input('deployment_model', 'saas');
            $bOwnerId     = (int) $request->input('business_owner_user_id', 0);
            $tOwnerId     = (int) $request->input('technical_owner_user_id', 0);
            $scId         = (int) $request->input('service_center_id', 0);
            $costCenter   = trim((string) $request->input('cost_center', '')) ?: null;
            $usersCountStr= trim((string) $request->input('estimated_users_count', ''));
            $oneTimeStr   = trim((string) $request->input('estimated_one_time_cost', ''));
            $annualStr    = trim((string) $request->input('estimated_annual_cost', ''));

            $blueprint = $this->blueprintService->getBlueprintById($blueprintId);

            // Dynamische Intake-Felder sammeln
            $intakeData = [];
            foreach ($blueprint->intakeFormSchema as $field) {
                $fKey = (string) ($field['key'] ?? '');
                if ($fKey !== '') {
                    $val = $request->input('intake_' . $fKey, null);
                    if ($val !== null && $val !== '') {
                        $intakeData[$fKey] = $val;
                    }
                }
            }

            $actorId = (int) Session::get('user_id', 1);
            $dto = new CreateProcurementRequestDto(
                blueprintId:          $blueprint->id,
                title:                $title,
                applicationName:      $appName,
                vendorName:           $vendorName,
                targetVersion:        $version,
                deploymentModel:      ApplicationDeploymentModel::tryFrom($deployStr) ?? ApplicationDeploymentModel::SAAS,
                requesterUserId:      $actorId,
                businessOwnerUserId:  $bOwnerId > 0 ? $bOwnerId : null,
                technicalOwnerUserId: $tOwnerId > 0 ? $tOwnerId : null,
                serviceCenterId:      $scId > 0 ? $scId : $blueprint->defaultServiceCenterId,
                costCenter:           $costCenter,
                estimatedUsersCount:  $usersCountStr !== '' ? (int) $usersCountStr : null,
                estimatedOneTimeCost: $oneTimeStr !== '' ? (float) str_replace(',', '.', $oneTimeStr) : null,
                estimatedAnnualCost:  $annualStr !== '' ? (float) str_replace(',', '.', $annualStr) : null,
                currency:             'EUR',
                intakeData:           $intakeData,
                submitImmediately:    true,
            );

            $created = $this->procurementService->createRequest($dto, $request->ip(), $request->userAgent());

            // Optional mitgelieferte Herstellerunterlage beim Erstantrag speichern
            $file = $request->file('initial_vendor_document');
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($file['tmp_name'])) {
                $docCatStr = (string) $request->input('initial_document_category', 'product_sheet');
                $docCat = ProcurementDocumentCategory::tryFrom($docCatStr) ?? ProcurementDocumentCategory::PRODUCT_SHEET;
                $this->procurementService->uploadAttachment(
                    new UploadProcurementAttachmentDto(
                        procurementId:    $created->id,
                        gateInstanceId:   null,
                        uploadedByUserId: $actorId,
                        documentCategory: $docCat,
                        originalFilename: (string) ($file['name'] ?? 'unterlage.txt'),
                        tmpFilePath:      (string) $file['tmp_name'],
                        mimeType:         (string) ($file['type'] ?? 'application/octet-stream'),
                        fileSizeBytes:    (int) ($file['size'] ?? 0),
                    ),
                    $request->ip(),
                    $request->userAgent()
                );
            }

            Session::flash('success', "Beschaffungsverfahren {$created->requestNumber} wurde erfolgreich gestartet.");
            Response::redirect('/app-procurement/' . $created->id);
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/create');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen der Beschaffungsakte: ' . $e->getMessage());
            Response::redirect('/app-procurement/create');
        }
    }

    public function show(Request $request, string $id): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            $comments = $this->procurementService->getCommentsForRequest($proc->id);
            $attachments = $this->procurementService->getAttachmentsForRequest($proc->id);
            $votes = $this->procurementService->getVotesForRequest($proc->id);
            $clarifications = $this->procurementService->getClarificationsForRequest($proc->id);

            $currentUserId  = (int) Session::get('user_id', 0);
            $roleSlug       = (string) Session::get('role_slug', 'requester');
            $canDecideGates = $roleSlug === 'admin' || Session::hasPermission('procurement.gate.decide') || Session::hasPermission('procurement.manage');
            $canVote        = $canDecideGates;
            $canReopen      = $roleSlug === 'admin' || Session::hasPermission('procurement.gate.reopen') || Session::hasPermission('procurement.manage');
            $canAdhoc       = $roleSlug === 'admin' || Session::hasPermission('procurement.gate.adhoc') || Session::hasPermission('procurement.manage');
            $canClarify     = $roleSlug === 'admin' || Session::hasPermission('procurement.clarification.request') || Session::hasPermission('procurement.gate.decide') || Session::hasPermission('procurement.manage');
            $canTransition  = $roleSlug === 'admin' || Session::hasPermission('procurement.transition') || Session::hasPermission('procurement.manage');
            $canExportPdf   = $roleSlug === 'admin' || Session::hasPermission('procurement.pdf.export') || $proc->requesterUserId === $currentUserId;
            $aiAvailable    = $this->aiAssistantService->isAiAnalysisAvailable($proc->serviceCenterId);

            View::render('procurement/show', [
                'pageTitle'          => $proc->requestNumber . ' – ' . $proc->applicationName . ' – ServiceAnker',
                'procurement'        => $proc,
                'gates'              => $gates,
                'comments'           => $comments,
                'attachments'        => $attachments,
                'votes'              => $votes,
                'clarifications'     => $clarifications,
                'documentCategories' => ProcurementDocumentCategory::cases(),
                'currentUserId'      => $currentUserId,
                'roleSlug'           => $roleSlug,
                'canDecideGates'     => $canDecideGates,
                'canVote'            => $canVote,
                'canReopen'          => $canReopen,
                'canAdhoc'           => $canAdhoc,
                'canClarify'         => $canClarify,
                'canTransition'      => $canTransition,
                'canExportPdf'       => $canExportPdf,
                'aiAvailable'        => $aiAvailable,
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement');
        }
    }

    public function decideGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $gates  = $this->procurementService->getGatesForRequest($procId);
            $targetGate = null;
            foreach ($gates as $g) {
                if ($g->id === $gId) {
                    $targetGate = $g;
                    break;
                }
            }
            if ($targetGate === null) {
                throw new NotFoundException('Prüf-Gate nicht gefunden.');
            }

            $formData = [];
            foreach ($targetGate->formSchema as $field) {
                $fKey = (string) ($field['key'] ?? '');
                if ($fKey !== '') {
                    $val = $request->input('gate_field_' . $fKey, null);
                    if ($val !== null) {
                        $formData[$fKey] = $val;
                    }
                }
            }

            $decisionRaw = (string) $request->input('decision_status', 'approved');
            $decisionStatus = ProcurementGateStatus::tryFrom($decisionRaw) ?? ProcurementGateStatus::APPROVED;
            $conditionsText = trim((string) $request->input('conditions_text', '')) ?: null;
            $decisionComment= trim((string) $request->input('decision_comment', '')) ?: null;
            $aiAssisted     = ((string) $request->input('ai_assisted', '0')) === '1';
            $aiSourcesRaw   = trim((string) $request->input('ai_source_attachment_ids', ''));
            $aiSourceIds    = [];
            if ($aiSourcesRaw !== '') {
                foreach (explode(',', $aiSourcesRaw) as $part) {
                    if (is_numeric(trim($part))) {
                        $aiSourceIds[] = (int) trim($part);
                    }
                }
            }

            $actorId = (int) Session::get('user_id', 1);
            $dto = new SubmitGateDecisionDto(
                procurementId:         $procId,
                gateInstanceId:        $gId,
                actorUserId:           $actorId,
                decisionStatus:        $decisionStatus,
                formData:              $formData,
                conditionsText:        $conditionsText,
                decisionComment:       $decisionComment,
                aiAssisted:            $aiAssisted,
                aiSourceAttachmentIds: $aiSourceIds,
            );

            $this->procurementService->submitGateDecision($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Prüf-Gate „{$targetGate->gateTitle}“ wurde mit Status [{$decisionStatus->label()}] gespeichert.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der Gate-Entscheidung: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function voteGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $voteRaw  = (string) $request->input('vote', 'approved');
            $reason   = trim((string) $request->input('reason', '')) ?: null;
            $conds    = trim((string) $request->input('conditions_text', '')) ?: null;
            $onBehalf = (int) $request->input('on_behalf_of_user_id', 0);

            $voteStatus = match ($voteRaw) {
                'approved_with_conditions' => ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
                'rejected'                 => ProcurementGateStatus::REJECTED,
                default                    => ProcurementGateStatus::APPROVED,
            };

            $dto = new SubmitGateVoteDto(
                procurementId:    $procId,
                gateInstanceId:   $gId,
                actorUserId:      (int) Session::get('user_id', 1),
                voteStatus:       $voteStatus,
                formData:         [],
                conditionsText:   $conds,
                decisionComment:  $reason,
                aiAssisted:       false,
                aiSourceAttachmentIds: [],
                onBehalfOfUserId: $onBehalf > 0 ? $onBehalf : null,
            );

            $this->procurementService->submitGateVote($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Ihre Stimme zum Prüf-Gate wurde erfolgreich verbucht.');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Stimmabgabe: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function requestClarification(Request $request, string $id, string $gateId): void
    {
        try {
            $procId   = (int) $id;
            $gId      = (int) $gateId;
            $question = trim((string) $request->input('question', ''));

            $dto = new RequestClarificationDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    (int) Session::get('user_id', 1),
                question:       $question,
            );

            $this->procurementService->requestClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Rückfrage wurde gestellt und an den Antragsteller übermittelt (Netto-SLA pausiert).');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Senden der Rückfrage: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function answerClarification(Request $request, string $id, string $clarId): void
    {
        try {
            $cId    = (int) $clarId;
            $answer = trim((string) $request->input('answer', ''));

            $dto = new AnswerClarificationDto(
                clarificationId: $cId,
                actorUserId:     (int) Session::get('user_id', 1),
                answer:          $answer,
            );

            $this->procurementService->answerClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Antwort auf die Rückfrage wurde gespeichert (Netto-SLA wieder aktiv).');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Beantworten der Rückfrage: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function reopenGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $reason = trim((string) $request->input('reason', ''));

            $dto = new ReopenGateDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    (int) Session::get('user_id', 1),
                reason:         $reason,
            );

            $this->procurementService->reopenGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Prüf-Gate wurde erfolgreich wiedereröffnet.');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Wiedereröffnung des Prüf-Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function insertAdhocGate(Request $request, string $id): void
    {
        try {
            $procId    = (int) $id;
            $title     = trim((string) $request->input('gate_title', ''));
            $stageKey  = trim((string) $request->input('stage_key', 'stage_adhoc'));
            $afterKey  = trim((string) $request->input('insert_after_gate_key', '')) ?: null;
            $assignType= trim((string) $request->input('assignee_type', 'role'));
            $assignVal = trim((string) $request->input('assignee_value', 'agent'));
            $quorum    = (int) $request->input('required_approvals_count', 1);
            $slaMin    = (int) $request->input('sla_target_minutes', 0);

            $dto = new InsertAdhocGateDto(
                procurementId:          $procId,
                actorUserId:            (int) Session::get('user_id', 1),
                gateTitle:              $title,
                stageKey:               $stageKey,
                insertAfterGateKey:     $afterKey,
                assigneeType:           $assignType !== '' ? $assignType : 'role',
                assigneeValue:          $assignVal !== '' ? $assignVal : 'agent',
                requiredApprovalsCount: max(1, $quorum),
                slaTargetMinutes:       $slaMin > 0 ? $slaMin : null,
            );

            $this->procurementService->insertAdhocGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Ad-hoc Prüf-Gate „{$title}“ wurde erfolgreich eingefügt.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Einfügen des Ad-hoc Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function addComment(Request $request, string $id): void
    {
        try {
            $procId = (int) $id;
            $body   = trim((string) $request->input('body', ''));
            $type   = (string) $request->input('comment_type', 'note');
            $internal = ((string) $request->input('is_internal', '0')) === '1';

            $this->procurementService->addComment(
                new AddProcurementCommentDto(
                    procurementId:  $procId,
                    gateInstanceId: null,
                    userId:         (int) Session::get('user_id', 1),
                    commentType:    $type,
                    isInternal:     $internal,
                    body:           $body,
                ),
                $request->ip(),
                $request->userAgent()
            );
            Session::flash('success', 'Nachricht / Stellungnahme wurde zur Beschaffungsakte hinzugefügt.');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function uploadAttachment(Request $request, string $id): void
    {
        try {
            $procId = (int) $id;
            $file   = $request->file('document');
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
                throw new ValidationException('Bitte wählen Sie eine gültige Datei zum Hochladen aus.');
            }

            $catStr = (string) $request->input('document_category', 'general');
            $cat    = ProcurementDocumentCategory::tryFrom($catStr) ?? ProcurementDocumentCategory::GENERAL;
            $gateId = (int) $request->input('gate_instance_id', 0);

            $att = $this->procurementService->uploadAttachment(
                new UploadProcurementAttachmentDto(
                    procurementId:    $procId,
                    gateInstanceId:   $gateId > 0 ? $gateId : null,
                    uploadedByUserId: (int) Session::get('user_id', 1),
                    documentCategory: $cat,
                    originalFilename: (string) ($file['name'] ?? 'dokument.txt'),
                    tmpFilePath:      (string) $file['tmp_name'],
                    mimeType:         (string) ($file['type'] ?? 'application/octet-stream'),
                    fileSizeBytes:    (int) ($file['size'] ?? 0),
                ),
                $request->ip(),
                $request->userAgent()
            );

            $extractHint = $att->hasExtractedText()
                ? ' (Dokumententext wurde lokal extrahiert und steht für die KI-Gate-Vorbefüllung bereit.)'
                : '';
            Session::flash('success', "Unterlage „{$att->originalFilename}“ [{$cat->label()}] hochgeladen{$extractHint}");
        } catch (Throwable $e) {
            Session::flash('error', 'Upload fehlgeschlagen: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function downloadAttachment(Request $request, string $id, string $attachmentId): void
    {
        $att = $this->procurementRepository->findAttachmentById((int) $attachmentId);
        if ($att === null || $att->procurementId !== (int) $id || !is_file($att->storagePath)) {
            Session::flash('error', 'Angeforderte Unterlage wurde nicht gefunden.');
            Response::redirect('/app-procurement/' . (int) $id);
            return;
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . addslashes(basename($att->originalFilename)) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . (string) filesize($att->storagePath));
        readfile($att->storagePath);
        exit;
    }

    public function executeTransition(Request $request, string $id): void
    {
        try {
            $procId = (int) $id;
            $dto = new ExecuteProcurementTransitionDto(
                procurementId:            $procId,
                actorUserId:              (int) Session::get('user_id', 1),
                createCmdbCi:             ((string) $request->input('create_cmdb_ci', '0')) === '1',
                cmdbCriticality:          (string) $request->input('cmdb_criticality', 'medium'),
                createSamContract:        ((string) $request->input('create_sam_contract', '0')) === '1',
                contractCancellationDays: (int) $request->input('contract_cancellation_days', 90),
                contractRenewalMonths:    (int) $request->input('contract_renewal_months', 12),
                createSamLicensePool:     ((string) $request->input('create_sam_license_pool', '0')) === '1',
                licenseMetric:            (string) $request->input('license_metric', 'named_user'),
                createRolloutChange:      ((string) $request->input('create_rollout_change', '0')) === '1',
                transitionNotes:          trim((string) $request->input('transition_notes', '')) ?: null,
            );

            $updated = $this->procurementService->executeTransition($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "1-Klick Go-Live Transition für {$updated->requestNumber} erfolgreich abgeschlossen und Abschluss-PDF archiviert.");
        } catch (Throwable $e) {
            Session::flash('error', 'Transition fehlgeschlagen: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function exportPdf(Request $request, string $id): void
    {
        try {
            $proc           = $this->procurementService->getRequestById((int) $id);
            $gates          = $this->procurementService->getGatesForRequest($proc->id);
            $attachments    = $this->procurementService->getAttachmentsForRequest($proc->id);
            $votes          = $this->procurementService->getVotesForRequest($proc->id);
            $clarifications = $this->procurementService->getClarificationsForRequest($proc->id);

            $pdfBytes = $this->pdfService->generateDossierPdf($proc, $gates, $attachments, $votes, $clarifications);
            $safeNum  = preg_replace('/[^A-Za-z0-9\-_]/', '_', $proc->requestNumber) ?: 'Dossier';
            $filename = "Beschaffungsdossier_{$safeNum}.pdf";

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . (string) strlen($pdfBytes));
            echo $pdfBytes;
            exit;
        } catch (Throwable $e) {
            Session::flash('error', 'PDF-Erzeugung fehlgeschlagen: ' . $e->getMessage());
            Response::redirect('/app-procurement/' . (int) $id);
        }
    }
}
