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
use App\DTOs\Contract\UpdateContractDto;
use App\DTOs\PaginationDto;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\UserRepository;
use App\Services\ContractService;
use DateTimeImmutable;
use PDO;
use Throwable;

final readonly class ContractController
{
    private ContractService $contractService;
    private UserRepository $userRepository;
    private CmdbRepository $cmdbRepository;
    private SoftwareLicenseRepository $licenseRepository;

    public function __construct(
        ?ContractService $contractService = null,
        ?UserRepository $userRepository = null,
        ?CmdbRepository $cmdbRepository = null,
        ?SoftwareLicenseRepository $licenseRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new PDO('sqlite::memory:');
        }

        $this->contractService   = $contractService ?? new ContractService($pdo);
        $this->userRepository     = $userRepository ?? new UserRepository($pdo);
        $this->cmdbRepository     = $cmdbRepository ?? new CmdbRepository($pdo);
        $this->licenseRepository  = $licenseRepository ?? new SoftwareLicenseRepository($pdo);
    }

    public function index(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', ''));
        $typeRaw   = trim((string) $request->input('type', ''));
        $search    = trim((string) $request->input('q', ''));

        $status = $statusRaw !== '' ? ContractStatus::tryFrom($statusRaw) : null;
        $type   = $typeRaw !== '' ? ContractType::tryFrom($typeRaw) : null;

        $totalContracts = $this->contractService->countContracts($status, $type, $search !== '' ? $search : null);
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalContracts,
            basePath:        '/contracts',
            queryParams:     [
                'status' => $statusRaw,
                'type'   => $typeRaw,
                'q'      => $search,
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
        );

        View::render('contracts/index', [
            'pageTitle'       => Translator::trans('cmdb.page_titles.contracts_index'),
            'contracts'       => $contracts,
            'totalContracts'  => $totalContracts,
            'pagination'      => $pagination,
            'selectedStatus'  => $statusRaw,
            'selectedType'    => $typeRaw,
            'searchQuery'     => $search,
            'contractStatuses'=> ContractStatus::cases(),
            'contractTypes'   => ContractType::cases(),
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
        try {
            $contractNumber = trim((string) $request->input('contract_number', ''));
            $title          = trim((string) $request->input('title', ''));
            $typeStr        = (string) $request->input('contract_type', 'maintenance');
            $vendorName     = trim((string) $request->input('vendor_name', ''));
            $costCenter     = trim((string) $request->input('cost_center', '')) ?: null;
            $costAmountStr  = trim((string) $request->input('cost_amount', ''));
            $costAmount     = $costAmountStr !== '' ? (float) str_replace(',', '.', $costAmountStr) : null;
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
            );

            $actorUserId = (int) Session::get('user_id', 0) ?: null;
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

        View::render('contracts/show', [
            'pageTitle'      => Translator::trans('cmdb.page_titles.contracts_show', ['title' => $contract->title]),
            'contract'       => $contract,
            'linkedAssets'   => $linkedAssets,
            'linkedLicenses' => $linkedLicenses,
            'allCis'         => $allCis,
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
        $contractId = (int) $id;

        try {
            $contractNumber = trim((string) $request->input('contract_number', ''));
            $title          = trim((string) $request->input('title', ''));
            $typeStr        = (string) $request->input('contract_type', 'maintenance');
            $vendorName     = trim((string) $request->input('vendor_name', ''));
            $costCenter     = trim((string) $request->input('cost_center', '')) ?: null;
            $costAmountStr  = trim((string) $request->input('cost_amount', ''));
            $costAmount     = $costAmountStr !== '' ? (float) str_replace(',', '.', $costAmountStr) : null;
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
            );

            $actorUserId = (int) Session::get('user_id', 0) ?: null;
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
        $contractId = (int) $id;

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->contractService->deleteContract($contractId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts');
    }

    public function linkAsset(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $ciItemId = (int) $request->input('ci_item_id', 0);

        if ($ciItemId <= 0) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_select_valid_ci'));
            Response::redirect('/contracts/' . $contractId);
            return;
        }

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->contractService->linkAsset($contractId, $ciItemId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_asset_linked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_asset_link_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }

    public function unlinkAsset(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $ciItemId = (int) $request->input('ci_item_id', 0);

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->contractService->unlinkAsset($contractId, $ciItemId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.contract_asset_unlinked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.contract_asset_unlink_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/contracts/' . $contractId);
    }
}

