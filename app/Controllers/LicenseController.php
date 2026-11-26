<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Contract\AssignLicenseDto;
use App\DTOs\Contract\CreateSoftwareLicenseDto;
use App\DTOs\Contract\UpdateSoftwareLicenseDto;
use App\Enums\LicenseModel;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\UserRepository;
use App\Services\LicenseComplianceService;
use DateTimeImmutable;
use PDO;
use Throwable;

final readonly class LicenseController
{
    private LicenseComplianceService $licenseService;
    private ContractRepository $contractRepository;
    private UserRepository $userRepository;
    private CmdbRepository $cmdbRepository;

    public function __construct(
        ?LicenseComplianceService $licenseService = null,
        ?ContractRepository $contractRepository = null,
        ?UserRepository $userRepository = null,
        ?CmdbRepository $cmdbRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new PDO('sqlite::memory:');
        }

        $this->licenseService     = $licenseService ?? new LicenseComplianceService($pdo);
        $this->contractRepository = $contractRepository ?? new ContractRepository($pdo);
        $this->userRepository     = $userRepository ?? new UserRepository($pdo);
        $this->cmdbRepository     = $cmdbRepository ?? new CmdbRepository($pdo);
    }

    public function index(Request $request): void
    {
        $search = trim((string) $request->input('q', ''));
        $licenses = $this->licenseService->getAllLicenses($search !== '' ? $search : null);
        $overview = $this->licenseService->getComplianceOverview();

        View::render('licenses/index', [
            'pageTitle'   => 'Software-Lizenzen (SAM) – ServiceAnker',
            'licenses'    => $licenses,
            'overview'    => $overview,
            'searchQuery' => $search,
        ]);
    }

    public function create(Request $request): void
    {
        $contracts = $this->contractRepository->findAll();

        View::render('licenses/create', [
            'pageTitle'     => 'Software-Lizenzpool anlegen – ServiceAnker',
            'contracts'     => $contracts,
            'licenseModels' => LicenseModel::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $name          = trim((string) $request->input('name', ''));
            $publisher     = trim((string) $request->input('publisher', ''));
            $modelStr      = (string) $request->input('license_model', 'named_user');
            $quantity      = (int) $request->input('total_quantity', 1);
            $contractId    = (int) $request->input('contract_id', 0) ?: null;
            $expiryDateStr = trim((string) $request->input('expiry_date', ''));

            $model = LicenseModel::tryFrom($modelStr) ?? LicenseModel::NAMED_USER;
            $expiryDate = $expiryDateStr !== '' ? new DateTimeImmutable($expiryDateStr) : null;

            $dto = new CreateSoftwareLicenseDto(
                name:          $name,
                publisher:     $publisher,
                licenseModel:  $model,
                totalQuantity: $quantity,
                contractId:    $contractId,
                expiryDate:    $expiryDate,
            );

            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $license = $this->licenseService->createLicense($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', "Lizenzpool '{$license->name}' erfolgreich angelegt.");
            Response::redirect('/licenses/' . $license->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/licenses/create');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen: ' . $e->getMessage());
            Response::redirect('/licenses/create');
        }
    }

    public function show(Request $request, string $id): void
    {
        $licenseId = (int) $id;
        $license = $this->licenseService->getLicenseById($licenseId);

        if ($license === null) {
            Session::flash('error', 'Software-Lizenz nicht gefunden.');
            Response::redirect('/licenses');
            return;
        }

        $assignments = $this->licenseService->getAssignments($licenseId);
        $compliance  = $this->licenseService->calculateComplianceQuotient($licenseId);
        $users       = $this->userRepository->findAllActive();
        $cis         = $this->cmdbRepository->findAll();

        View::render('licenses/show', [
            'pageTitle'   => $license->name . ' – ServiceAnker',
            'license'     => $license,
            'assignments' => $assignments,
            'compliance'  => $compliance,
            'users'       => $users,
            'cis'         => $cis,
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        $licenseId = (int) $id;
        $license = $this->licenseService->getLicenseById($licenseId);

        if ($license === null) {
            Session::flash('error', 'Software-Lizenz nicht gefunden.');
            Response::redirect('/licenses');
            return;
        }

        $contracts = $this->contractRepository->findAll();

        View::render('licenses/edit', [
            'pageTitle'     => "Software-Lizenz bearbeiten: {$license->name} – ServiceAnker",
            'license'       => $license,
            'contracts'     => $contracts,
            'licenseModels' => LicenseModel::cases(),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $licenseId = (int) $id;

        try {
            $name          = trim((string) $request->input('name', ''));
            $publisher     = trim((string) $request->input('publisher', ''));
            $modelStr      = (string) $request->input('license_model', 'named_user');
            $quantity      = (int) $request->input('total_quantity', 1);
            $contractId    = (int) $request->input('contract_id', 0) ?: null;
            $expiryDateStr = trim((string) $request->input('expiry_date', ''));

            $model = LicenseModel::tryFrom($modelStr) ?? LicenseModel::NAMED_USER;
            $expiryDate = $expiryDateStr !== '' ? new DateTimeImmutable($expiryDateStr) : null;

            $dto = new UpdateSoftwareLicenseDto(
                id:            $licenseId,
                name:          $name,
                publisher:     $publisher,
                licenseModel:  $model,
                totalQuantity: $quantity,
                contractId:    $contractId,
                expiryDate:    $expiryDate,
            );

            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $updated = $this->licenseService->updateLicense($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', "Lizenz '{$updated->name}' erfolgreich aktualisiert.");
            Response::redirect('/licenses/' . $licenseId);
        } catch (NotFoundException) {
            Session::flash('error', 'Software-Lizenz nicht gefunden.');
            Response::redirect('/licenses');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/licenses/' . $licenseId . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren: ' . $e->getMessage());
            Response::redirect('/licenses/' . $licenseId . '/edit');
        }
    }

    public function delete(Request $request, string $id): void
    {
        $licenseId = (int) $id;

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->licenseService->deleteLicense($licenseId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', 'Software-Lizenz erfolgreich gelöscht.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Löschen: ' . $e->getMessage());
        }

        Response::redirect('/licenses');
    }

    public function assign(Request $request, string $id): void
    {
        $licenseId = (int) $id;
        $targetType = (string) $request->input('target_type', 'user');
        $userId     = $targetType === 'user' ? (int) $request->input('user_id', 0) ?: null : null;
        $ciItemId   = $targetType === 'ci' ? (int) $request->input('ci_item_id', 0) ?: null : null;

        try {
            $dto = new AssignLicenseDto(
                licenseId: $licenseId,
                userId:    $userId,
                ciItemId:  $ciItemId,
            );

            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->licenseService->assignLicense($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', 'Lizenz erfolgreich zugewiesen.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Zuweisung: ' . $e->getMessage());
        }

        Response::redirect('/licenses/' . $licenseId);
    }

    public function unassign(Request $request, string $id): void
    {
        $licenseId = (int) $id;
        $assignmentId = (int) $request->input('assignment_id', 0);

        try {
            $actorUserId = (int) Session::get('user_id', 0) ?: null;
            $this->licenseService->unassignLicense($assignmentId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', 'Lizenzzuweisung erfolgreich aufgehoben.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aufheben der Zuweisung: ' . $e->getMessage());
        }

        Response::redirect('/licenses/' . $licenseId);
    }
}

