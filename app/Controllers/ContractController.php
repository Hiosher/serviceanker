<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\UpdateContractDto;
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

        $contracts = $this->contractService->getAllContracts($status, $type, $search !== '' ? $search : null);

        View::render('contracts/index', [
            'pageTitle'       => 'IT-Verträge – ServiceAnker',
            'contracts'       => $contracts,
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
            'pageTitle'        => 'Neuen Vertrag anlegen – ServiceAnker',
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

            Session::flash('success', "Vertrag '{$contract->title}' ({$contract->contractNumber}) erfolgreich angelegt.");
            Response::redirect('/contracts/' . $contract->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/contracts/create');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen des Vertrags: ' . $e->getMessage());
            Response::redirect('/contracts/create');
        }
    }

    public function show(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $contract = $this->contractService->getContractById($contractId);

        if ($contract === null) {
            Session::flash('error', 'Vertrag nicht gefunden.');
            Response::redirect('/contracts');
            return;
        }

        $linkedAssets = $this->contractService->getLinkedAssets($contractId);
        $linkedLicenses = $this->licenseRepository->findLicensesForContract($contractId);
        $allCis = $this->cmdbRepository->findAll();

        View::render('contracts/show', [
            'pageTitle'      => $contract->title . ' – ServiceAnker',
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
            Session::flash('error', 'Vertrag nicht gefunden.');
            Response::redirect('/contracts');
            return;
        }

        $users = $this->userRepository->findAllActive();

        View::render('contracts/edit', [
            'pageTitle'        => "Vertrag bearbeiten: {$contract->title} – ServiceAnker",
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

            Session::flash('success', "Vertrag '{$updated->title}' erfolgreich aktualisiert.");
            Response::redirect('/contracts/' . $contractId);
        } catch (NotFoundException) {
            Session::flash('error', 'Vertrag nicht gefunden.');
            Response::redirect('/contracts');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/contracts/' . $contractId . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren: ' . $e->getMessage());
            Response::redirect('/contracts/' . $contractId . '/edit');
        }
    }

    public function delete(Request $request, string $id): void
    {
        $contractId = (int) $id;

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->contractService->deleteContract($contractId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', 'Vertrag erfolgreich gelöscht.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Löschen des Vertrags: ' . $e->getMessage());
        }

        Response::redirect('/contracts');
    }

    public function linkAsset(Request $request, string $id): void
    {
        $contractId = (int) $id;
        $ciItemId = (int) $request->input('ci_item_id', 0);

        if ($ciItemId <= 0) {
            Session::flash('error', 'Bitte wähle ein gültiges CI aus.');
            Response::redirect('/contracts/' . $contractId);
            return;
        }

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->contractService->linkAsset($contractId, $ciItemId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', 'Asset erfolgreich mit dem Vertrag verknüpft.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Verknüpfen: ' . $e->getMessage());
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
            Session::flash('success', 'Verknüpfung zum Asset erfolgreich entfernt.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aufheben der Verknüpfung: ' . $e->getMessage());
        }

        Response::redirect('/contracts/' . $contractId);
    }
}

