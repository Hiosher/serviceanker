<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\SaveContractPolicyRuleDto;
use App\DTOs\Contract\UpdateContractDto;
use App\DTOs\Contract\UploadContractAttachmentDto;
use App\DTOs\PaginationDto;
use App\Enums\ContractDocumentCategory;
use App\Enums\ContractPolicyRuleType;
use App\Enums\ContractPolicySeverity;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\UserRepository;
use App\Services\ContractAttachmentService;
use App\Services\ContractPolicyEvaluationService;
use App\Services\ContractService;
use DateTimeImmutable;
use PDO;
use Throwable;

final readonly class ContractController
{
    private ContractService $contractService;
    private ContractAttachmentService $attachmentService;
    private ContractPolicyEvaluationService $policyService;
    private UserRepository $userRepository;
    private CmdbRepository $cmdbRepository;
    private SoftwareLicenseRepository $licenseRepository;

    public function __construct(
        ?ContractService $contractService = null,
        ?UserRepository $userRepository = null,
        ?CmdbRepository $cmdbRepository = null,
        ?SoftwareLicenseRepository $licenseRepository = null,
        ?ContractAttachmentService $attachmentService = null,
        ?ContractPolicyEvaluationService $policyService = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new PDO('sqlite::memory:');
        }

        $this->policyService     = $policyService ?? new ContractPolicyEvaluationService($pdo);
        $this->attachmentService = $attachmentService ?? new ContractAttachmentService(pdo: $pdo, policyService: $this->policyService);
        $this->contractService   = $contractService ?? new ContractService(
            pdo:               $pdo,
            attachmentService: $this->attachmentService,
            policyService:     $this->policyService,
        );
        $this->userRepository    = $userRepository ?? new UserRepository($pdo);
        $this->cmdbRepository    = $cmdbRepository ?? new CmdbRepository($pdo);
        $this->licenseRepository = $licenseRepository ?? new SoftwareLicenseRepository($pdo);
    }

    public function index(Request $request): void
    {
        $statusRaw   = trim((string) $request->input('status', ''));
        $typeRaw     = trim((string) $request->input('type', ''));
        $hasCostsRaw = trim((string) $request->input('has_costs', ''));
        $search      = trim((string) $request->input('q', ''));

        $status = $statusRaw !== '' ? ContractStatus::tryFrom($statusRaw) : null;
        $type   = $typeRaw !== '' ? ContractType::tryFrom($typeRaw) : null;
        $hasCostsFilter = match ($hasCostsRaw) {
            '1' => true,
            '0' => false,
            default => null,
        };

        $totalContracts = $this->contractService->countContracts($status, $type, $search !== '' ? $search : null, $hasCostsFilter);
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalContracts,
            basePath:        '/contracts',
            queryParams:     [
                'status'    => $statusRaw,
                'type'      => $typeRaw,
                'has_costs' => $hasCostsRaw,
                'q'         => $search,
            ],
            autoModeEnabled: true,
            viewportKey:     'contracts',
        );

        $contracts = $this->contractService->getAllContracts(
            $status,
            $type,
            $search !== '' ? $search : null,
            $pagination->limit(),
            $pagination->offset(),
            $hasCostsFilter,
        );

        $openViolationsCount = 0;
        try {
            $openViolationsCount = $this->policyService->countOpenViolations();
        } catch (Throwable) {
            $openViolationsCount = 0;
        }

        View::render('contracts/index', [
            'pageTitle'           => Translator::trans('cmdb.page_titles.contracts_index'),
            'contracts'           => $contracts,
            'totalContracts'      => $totalContracts,
            'pagination'          => $pagination,
            'selectedStatus'      => $statusRaw,
            'selectedType'        => $typeRaw,
            'selectedHasCosts'    => $hasCostsRaw,
            'searchQuery'         => $search,
            'contractStatuses'    => ContractStatus::cases(),
            'contractTypes'       => ContractType::cases(),
            'openViolationsCount' => $openViolationsCount,
        ]);
    }

    public function create(Request $request): void
    {
        $users = $this->userRepository->findAllActive();
        $nextNumber = $this->contractService->generateNextContractNumber();

        View::render('contracts/create', [
            'pageTitle'        => Translator::trans('cmdb.page_titles.contracts_create'),
            'users'            => $users,
            'nextNumber'       => $nextNumber,
            'contractStatuses' => ContractStatus::cases(),
            'contractTypes'    => ContractType::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $contractNumber = trim((string) $request->input('contract_number', ''));
            $title          = trim((string) $request->input('title', ''));
            $typeStr        = (string) $request->input('contract_type', 'maintenance');
            $vendorName     = trim((string) $request->input('vendor_name', ''));
            $costCenter     = trim((string) $request->input('cost_center', '')) ?: null;
            $hasCosts       = $request->input('has_costs', '0') === '1';
            $costAmountStr  = trim((string) $request->input('cost_amount', ''));
            $costAmount     = $hasCosts && $costAmountStr !== '' ? (float) str_replace(',', '.', $costAmountStr) : null;
            $costInterval   = (string) $request->input('cost_interval', 'yearly');
            $startDateStr   = (string) $request->input('start_date', '');
            $endDateStr     = trim((string) $request->input('end_date', ''));
            $cancelDays     = (int) $request->input('cancellation_period_days', 90);
            $renewalMonths  = (int) $request->input('auto_renewal_months', 12);
            $statusStr      = (string) $request->input('status', 'active');
            $respUserId     = (int) $request->input('responsible_user_id', 0);
            $notes          = trim((string) $request->input('notes', '')) ?: null;

            $contractType = ContractType::tryFrom($typeStr) ?? ContractType::MAINTENANCE;
            $status       = ContractStatus::tryFrom($statusStr) ?? ContractStatus::ACTIVE;
            $startDate    = $startDateStr !== '' ? new DateTimeImmutable($startDateStr) : new DateTimeImmutable('now');
            $endDate      = $endDateStr !== '' ? new DateTimeImmutable($endDateStr) : null;

            $dto = new CreateContractDto(
                contractNumber:         $contractNumber,
                title:                  $title,
                contractType:           $contractType,
                vendorName:             $vendorName,
                costCenter:             $costCenter,
                costAmount:             $costAmount,
                costInterval:           $costInterval,
                startDate:              $startDate,
                endDate:                $endDate,
                cancellationPeriodDays: $cancelDays,
                autoRenewalMonths:      $renewalMonths,
                status:                 $status,
                responsibleUserId:      $respUserId,
                notes:                  $notes,
                hasCosts:               $hasCosts,
            );

            $contract = $this->contractService->createContract($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', Translator::trans('cmdb.messages.contract_created', [
                'title'  => $contract->title,
                'number' => $contract->contractNumber,
            ]));
            Response::redirect('/contracts/' . $contract->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/contracts/create');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_create_error', ['message' => $e->getMessage()]));
            Response::redirect('/contracts/create');
        }
    }

    public function show(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $contract = $this->contractService->getContractById($contractId);

        if ($contract === null) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_not_found'));
            Response::redirect('/contracts');
            return;
        }

        $linkedAssets = $this->contractService->getLinkedAssets($contractId);
        $linkedLicenses = $this->licenseRepository->findLicensesForContract($contractId);
        $allCis = $this->cmdbRepository->findAll();

        $attachments = [];
        try {
            $attachments = $this->attachmentService->getAttachmentsForContract($contractId);
        } catch (Throwable) {
            $attachments = [];
        }

        $openViolations = [];
        try {
            $openViolations = $this->policyService->getOpenViolationsForContract($contractId);
        } catch (Throwable) {
            $openViolations = [];
        }

        View::render('contracts/show', [
            'pageTitle'          => Translator::trans('cmdb.page_titles.contracts_show', ['title' => $contract->title]),
            'contract'           => $contract,
            'linkedAssets'       => $linkedAssets,
            'linkedLicenses'     => $linkedLicenses,
            'allCis'             => $allCis,
            'attachments'        => $attachments,
            'openViolations'     => $openViolations,
            'documentCategories' => ContractDocumentCategory::cases(),
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $contract = $this->contractService->getContractById($contractId);

        if ($contract === null) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_not_found'));
            Response::redirect('/contracts');
            return;
        }

        $users = $this->userRepository->findAllActive();

        View::render('contracts/edit', [
            'pageTitle'        => Translator::trans('cmdb.page_titles.contracts_edit', ['title' => $contract->title]),
            'contract'         => $contract,
            'users'            => $users,
            'contractStatuses' => ContractStatus::cases(),
            'contractTypes'    => ContractType::cases(),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;

        try {
            $contractNumber = trim((string) $request->input('contract_number', ''));
            $title          = trim((string) $request->input('title', ''));
            $typeStr        = (string) $request->input('contract_type', 'maintenance');
            $vendorName     = trim((string) $request->input('vendor_name', ''));
            $costCenter     = trim((string) $request->input('cost_center', '')) ?: null;
            $hasCosts       = $request->input('has_costs', '0') === '1';
            $costAmountStr  = trim((string) $request->input('cost_amount', ''));
            $costAmount     = $hasCosts && $costAmountStr !== '' ? (float) str_replace(',', '.', $costAmountStr) : null;
            $costInterval   = (string) $request->input('cost_interval', 'yearly');
            $startDateStr   = (string) $request->input('start_date', '');
            $endDateStr     = trim((string) $request->input('end_date', ''));
            $cancelDays     = (int) $request->input('cancellation_period_days', 90);
            $renewalMonths  = (int) $request->input('auto_renewal_months', 12);
            $statusStr      = (string) $request->input('status', 'active');
            $respUserId     = (int) $request->input('responsible_user_id', 0);
            $notes          = trim((string) $request->input('notes', '')) ?: null;

            $contractType = ContractType::tryFrom($typeStr) ?? ContractType::MAINTENANCE;
            $status       = ContractStatus::tryFrom($statusStr) ?? ContractStatus::ACTIVE;
            $startDate    = $startDateStr !== '' ? new DateTimeImmutable($startDateStr) : new DateTimeImmutable('now');
            $endDate      = $endDateStr !== '' ? new DateTimeImmutable($endDateStr) : null;

            $dto = new UpdateContractDto(
                id:                     $contractId,
                contractNumber:         $contractNumber,
                title:                  $title,
                contractType:           $contractType,
                vendorName:             $vendorName,
                costCenter:             $costCenter,
                costAmount:             $costAmount,
                costInterval:           $costInterval,
                startDate:              $startDate,
                endDate:                $endDate,
                cancellationPeriodDays: $cancelDays,
                autoRenewalMonths:      $renewalMonths,
                status:                 $status,
                responsibleUserId:      $respUserId,
                notes:                  $notes,
                hasCosts:               $hasCosts,
            );

            $updated = $this->contractService->updateContract($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', Translator::trans('cmdb.messages.contract_updated', ['title' => $updated->title]));
            Response::redirect('/contracts/' . $contractId);
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_not_found'));
            Response::redirect('/contracts');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/contracts/' . $contractId . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_update_error', ['message' => $e->getMessage()]));
            Response::redirect('/contracts/' . $contractId . '/edit');
        }
    }

    public function delete(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;

        try {
            $this->contractService->deleteContract($contractId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts');
    }

    public function linkAsset(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;
        $ciItemId = (int) $request->input('ci_item_id', 0);

        if ($ciItemId <= 0) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_select_valid_ci'));
            Response::redirect('/contracts/' . $contractId);
            return;
        }

        try {
            $this->contractService->linkAsset($contractId, $ciItemId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_asset_linked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_asset_link_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }

    public function unlinkAsset(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;
        $ciItemId = (int) $request->input('ci_item_id', 0);

        try {
            $this->contractService->unlinkAsset($contractId, $ciItemId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_asset_unlinked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_asset_unlink_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }

    // =========================================================================
    // VERTRAGSDOKUMENTE / ANHÄNGE (F-110)
    // =========================================================================

    public function uploadAttachment(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;
        $uploadedFile = $request->file('attachment');

        if ($uploadedFile === null) {
            Session::flash('error', Translator::trans('cmdb.contracts.attachments.error_no_file'));
            Response::redirect('/contracts/' . $contractId);
            return;
        }

        $categoryRaw = trim((string) $request->input('document_category', 'other'));
        $category = ContractDocumentCategory::tryFrom($categoryRaw) ?? ContractDocumentCategory::OTHER;
        $description = trim((string) $request->input('description', '')) ?: null;

        try {
            $attachment = $this->attachmentService->uploadAttachment(
                new UploadContractAttachmentDto(
                    contractId:       $contractId,
                    uploadedByUserId: $actorUserId,
                    documentCategory: $category,
                    description:      $description,
                    originalFilename: $uploadedFile->originalName,
                    tmpFilePath:      $uploadedFile->tmpPath,
                    mimeType:         'application/octet-stream',
                    fileSizeBytes:    $uploadedFile->sizeBytes,
                    errorCode:        $uploadedFile->errorCode,
                ),
                $request->ip(),
                $request->userAgent(),
            );

            Session::flash('success', Translator::trans('cmdb.messages.contract_attachment_uploaded', [
                'filename' => $attachment->originalFilename,
            ]));
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_not_found'));
            Response::redirect('/contracts');
            return;
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_attachment_upload_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }

    public function downloadAttachment(Request $request, string $id, string $attachmentId): void
    {
        $contractId = (int) $id;
        $attId = (int) $attachmentId;

        try {
            $resolved = $this->attachmentService->resolveDownloadFile($contractId, $attId);
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('cmdb.contracts.attachments.error_not_found'));
            Response::redirect('/contracts/' . $contractId);
            return;
        }

        $attachment = $resolved['attachment'];
        $filePath = $resolved['absolutePath'];
        $safeFilename = str_replace(["\r", "\n", '"', '/', '\\'], '', basename($attachment->originalFilename)) ?: 'contract-document';

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Content-Length: ' . (string) filesize($filePath));
        readfile($filePath);
        exit;
    }

    public function deleteAttachment(Request $request, string $id, string $attachmentId): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $contractId = (int) $id;
        $attId = (int) $attachmentId;

        try {
            $this->attachmentService->deleteAttachment($contractId, $attId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_attachment_deleted'));
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('cmdb.contracts.attachments.error_not_found'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_attachment_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }

    // =========================================================================
    // CONTRACT HEALTH & POLICIES (F-110)
    // =========================================================================

    public function health(Request $request): void
    {
        $severityRaw = trim((string) $request->input('severity', ''));
        $ruleIdRaw   = (int) $request->input('rule_id', 0);

        $severityFilter = ContractPolicySeverity::tryFrom($severityRaw)?->value;
        $ruleIdFilter = $ruleIdRaw > 0 ? $ruleIdRaw : null;

        $data = $this->policyService->getHealthDashboardStats($severityFilter, $ruleIdFilter);
        $pagedViolations = PaginationDto::paginateArray(
            allItems:    $data['violations'],
            request:     $request,
            basePath:    '/contracts/health',
            queryParams: [
                'severity' => $severityFilter ?? '',
                'rule_id'  => $ruleIdFilter !== null ? (string) $ruleIdFilter : '',
            ],
        );

        View::render('contracts/health', [
            'pageTitle'          => Translator::trans('cmdb.page_titles.contracts_health'),
            'rules'              => $data['rules'],
            'violations'         => $pagedViolations['items'],
            'pagination'         => $pagedViolations['pagination'],
            'stats'              => $data['stats'],
            'totalOpen'          => $data['total_violations'],
            'selectedSeverity'   => $severityFilter ?? '',
            'selectedRuleId'     => $ruleIdFilter ?? 0,
            'ruleTypes'          => ContractPolicyRuleType::cases(),
            'severities'         => ContractPolicySeverity::cases(),
            'contractTypes'      => ContractType::cases(),
            'documentCategories' => ContractDocumentCategory::cases(),
        ]);
    }

    public function runHealthAudit(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $result = $this->policyService->evaluateAllRules($actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_health_audit_done', [
                'contracts'  => $result->evaluatedContractsCount,
                'rules'      => $result->activeRulesCount,
                'violations' => $result->totalViolationsCount,
            ]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_health_audit_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/health');
    }

    public function storePolicyRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $dto = $this->buildPolicyRuleDtoFromRequest($request, null);
            $rule = $this->policyService->createRule($dto, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_policy_rule_created', ['name' => $rule->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/health');
    }

    public function updatePolicyRule(Request $request, string $ruleId): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $dto = $this->buildPolicyRuleDtoFromRequest($request, (int) $ruleId);
            $rule = $this->policyService->updateRule($dto, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_policy_rule_updated', ['name' => $rule->name]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/health');
    }

    public function togglePolicyRule(Request $request, string $ruleId): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $isActive = $request->input('is_active', '0') === '1';

        try {
            $rule = $this->policyService->toggleRule((int) $ruleId, $isActive, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans(
                $rule->isActive ? 'cmdb.messages.contract_policy_rule_enabled' : 'cmdb.messages.contract_policy_rule_disabled',
                ['name' => $rule->name]
            ));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/health');
    }

    public function deletePolicyRule(Request $request, string $ruleId): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $this->policyService->deleteRule((int) $ruleId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_policy_rule_deleted'));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/health');
    }

    private function buildPolicyRuleDtoFromRequest(Request $request, ?int $ruleId): SaveContractPolicyRuleDto
    {
        $code        = trim((string) $request->input('code', ''));
        $name        = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        $severityRaw = trim((string) $request->input('severity', 'warning'));
        $filterRaw   = trim((string) $request->input('filter_contract_type', ''));
        $ruleTypeRaw = trim((string) $request->input('rule_type', 'missing_document'));
        $isActive    = $request->input('is_active', '0') === '1';

        $severity = ContractPolicySeverity::tryFrom($severityRaw) ?? ContractPolicySeverity::WARNING;
        $filterType = $filterRaw !== '' ? ContractType::tryFrom($filterRaw) : null;
        $ruleType = ContractPolicyRuleType::tryFrom($ruleTypeRaw) ?? ContractPolicyRuleType::MISSING_DOCUMENT;

        $parameters = null;
        if ($ruleType->parameterMode() === 'days') {
            $parameters = ['max_days' => (int) $request->input('param_max_days', $ruleType->defaultDays() ?? 30)];
        } elseif ($ruleType->parameterMode() === 'document_category') {
            $parameters = ['document_category' => trim((string) $request->input('param_document_category', ContractDocumentCategory::MAIN_CONTRACT->value))];
        }

        return new SaveContractPolicyRuleDto(
            id:                 $ruleId,
            code:               $code,
            name:               $name,
            description:        $description,
            severity:           $severity,
            filterContractType: $filterType,
            ruleType:           $ruleType,
            parameters:         $parameters,
            isActive:           $isActive,
        );
    }
}
