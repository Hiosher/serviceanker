<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\Contract\AssignLicenseDto;
use App\DTOs\Contract\CreateSoftwareLicenseDto;
use App\DTOs\Contract\UpdateSoftwareLicenseDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\LicenseAssignment;
use App\Models\SoftwareLicense;
use App\Repositories\AuditLogRepository;
use App\Repositories\SoftwareLicenseRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für Software Asset Management (SAM) und Lizenz-Compliance (F-031).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verwaltet Software-Lizenzpools, erzwingt bei Zuweisungen die strikte XOR-Regel (entweder Benutzer
 *   ODER Configuration Item) samt Dublettenschutz und berechnet Überbuchungs- sowie Compliance-Kennzahlen.
 * - Transaktionshoheit (Architekturregel 5) und lückenloser Append-Only Audit-Trail (Architekturregel 7).
 */
class LicenseComplianceService
{
    private PDO $pdo;
    private SoftwareLicenseRepository $licenseRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;

    public function __construct(
        ?PDO $pdo = null,
        ?SoftwareLicenseRepository $licenseRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo               = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->licenseRepository = $licenseRepository ?? new SoftwareLicenseRepository($this->pdo);
        $this->auditLogRepository= $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock             = $clock ?? new SystemClock();
    }

    public function createLicense(CreateSoftwareLicenseDto $dto, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): SoftwareLicense
    {
        $this->validateLicenseData($dto->name, $dto->publisher, $dto->totalQuantity);

        $this->beginTransaction();
        try {
            $id = $this->licenseRepository->insert($dto);
            $license = $this->licenseRepository->findById($id);

            if ($license === null) {
                throw new \RuntimeException('Software-Lizenz konnte nach dem Anlegen nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'software_license',
                entityId:    $id,
                action:      'license_created',
                oldValues:   null,
                newValues:   [
                    'name'           => $license->name,
                    'publisher'      => $license->publisher,
                    'license_model'  => $license->licenseModel->value,
                    'total_quantity' => $license->totalQuantity,
                    'contract_id'    => $license->contractId,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            return $license;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function updateLicense(UpdateSoftwareLicenseDto $dto, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): SoftwareLicense
    {
        $existing = $this->licenseRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException("Software-Lizenz mit ID {$dto->id} nicht gefunden.");
        }

        $this->validateLicenseData($dto->name, $dto->publisher, $dto->totalQuantity);

        $this->beginTransaction();
        try {
            $this->licenseRepository->update($dto);
            $updated = $this->licenseRepository->findById($dto->id);

            if ($updated === null) {
                throw new \RuntimeException('Aktualisierte Software-Lizenz konnte nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'software_license',
                entityId:    $dto->id,
                action:      'license_updated',
                oldValues:   [
                    'name'           => $existing->name,
                    'total_quantity' => $existing->totalQuantity,
                ],
                newValues:   [
                    'name'           => $updated->name,
                    'total_quantity' => $updated->totalQuantity,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            return $updated;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function deleteLicense(int $id, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): void
    {
        $existing = $this->licenseRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("Software-Lizenz mit ID {$id} nicht gefunden.");
        }

        $this->beginTransaction();
        try {
            $this->licenseRepository->delete($id);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'software_license',
                entityId:    $id,
                action:      'license_deleted',
                oldValues:   [
                    'name'      => $existing->name,
                    'publisher' => $existing->publisher,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function assignLicense(AssignLicenseDto $dto, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): LicenseAssignment
    {
        $license = $this->licenseRepository->findById($dto->licenseId);
        if ($license === null) {
            throw new NotFoundException("Software-Lizenz mit ID {$dto->licenseId} nicht gefunden.");
        }

        if (($dto->userId === null && $dto->ciItemId === null) || ($dto->userId !== null && $dto->ciItemId !== null)) {
            throw new ValidationException('Eine Lizenz muss entweder einem Benutzer ODER einem Configuration Item zugewiesen werden.', [
                'target' => 'Genau ein Ziel (Benutzer oder Gerät) erforderlich.'
            ]);
        }

        // Doppelzuweisung verhindern
        if ($dto->userId !== null && $this->licenseRepository->isAssignedToUser($dto->licenseId, $dto->userId)) {
            throw new ValidationException('Dieser Benutzer hat bereits eine Zuweisung für diese Software-Lizenz.', [
                'user_id' => 'Bereits zugewiesen'
            ]);
        }

        if ($dto->ciItemId !== null && $this->licenseRepository->isAssignedToCi($dto->licenseId, $dto->ciItemId)) {
            throw new ValidationException('Dieses Endgerät/CI hat bereits eine Zuweisung für diese Software-Lizenz.', [
                'ci_item_id' => 'Bereits zugewiesen'
            ]);
        }

        $this->beginTransaction();
        try {
            $assignmentId = $this->licenseRepository->assign($dto);
            $assignment = $this->licenseRepository->getAssignmentById($assignmentId);

            if ($assignment === null) {
                throw new \RuntimeException('Lizenzzuweisung konnte nach dem Speichern nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'software_license',
                entityId:    $dto->licenseId,
                action:      'license_assigned',
                oldValues:   null,
                newValues:   [
                    'assignment_id' => $assignmentId,
                    'user_id'       => $dto->userId,
                    'ci_item_id'    => $dto->ciItemId,
                    'target_label'  => $assignment->getTargetLabel(),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            return $assignment;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function unassignLicense(
        int $assignmentId,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
        ?int $expectedLicenseId = null,
    ): void {
        $assignment = $this->licenseRepository->getAssignmentById($assignmentId);
        if ($assignment === null) {
            throw new NotFoundException("Lizenzzuweisung mit ID {$assignmentId} nicht gefunden.");
        }
        if ($expectedLicenseId !== null && $assignment->licenseId !== $expectedLicenseId) {
            throw new NotFoundException("Lizenzzuweisung mit ID {$assignmentId} gehört nicht zur Software-Lizenz #{$expectedLicenseId}.");
        }

        $this->beginTransaction();
        try {
            $this->licenseRepository->unassign($assignmentId);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'software_license',
                entityId:    $assignment->licenseId,
                action:      'license_unassigned',
                oldValues:   [
                    'assignment_id' => $assignmentId,
                    'user_id'       => $assignment->userId,
                    'ci_item_id'    => $assignment->ciItemId,
                    'target_label'  => $assignment->getTargetLabel(),
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function getLicenseById(int $id): ?SoftwareLicense
    {
        return $this->licenseRepository->findById($id);
    }

    /**
     * @return list<SoftwareLicense>
     */
    public function getAllLicenses(?string $search = null, ?int $limit = null, int $offset = 0): array
    {
        return $this->licenseRepository->findAll($search, $limit, $offset);
    }

    public function countLicenses(?string $search = null): int
    {
        return $this->licenseRepository->countAll($search);
    }

    /**
     * @return list<SoftwareLicense>
     */
    public function getLicensesForContract(int $contractId): array
    {
        return $this->licenseRepository->findLicensesForContract($contractId);
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignments(int $licenseId): array
    {
        return $this->licenseRepository->getAssignments($licenseId);
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignmentsForCi(int $ciItemId): array
    {
        return $this->licenseRepository->getAssignmentsForCi($ciItemId);
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignmentsForUser(int $userId): array
    {
        return $this->licenseRepository->getAssignmentsForUser($userId);
    }

    /**
     * Berechnet die Compliance-Kennzahlen für das SAM-Cockpit.
     *
     * @return array{
     *     totalLicenses: int,
     *     totalAllocatedSeats: int,
     *     totalAssignedSeats: int,
     *     totalOverbookedLicenses: int,
     *     complianceRate: float,
     *     underlicensedPools: list<SoftwareLicense>
     * }
     */
    public function getComplianceOverview(): array
    {
        $licenses = $this->licenseRepository->findAll();

        $totalLicenses = count($licenses);
        $totalAllocatedSeats = 0;
        $totalAssignedSeats = 0;
        $totalOverbookedLicenses = 0;
        $underlicensedPools = [];

        foreach ($licenses as $lic) {
            $totalAllocatedSeats += $lic->totalQuantity;
            $totalAssignedSeats += $lic->assignedCount;

            if ($lic->isOverbooked()) {
                $totalOverbookedLicenses++;
                $underlicensedPools[] = $lic;
            }
        }

        $compliantLicenses = $totalLicenses - $totalOverbookedLicenses;
        $complianceRate = $totalLicenses > 0
            ? round(($compliantLicenses / $totalLicenses) * 100, 1)
            : 100.0;

        return [
            'totalLicenses'           => $totalLicenses,
            'totalAllocatedSeats'     => $totalAllocatedSeats,
            'totalAssignedSeats'      => $totalAssignedSeats,
            'totalOverbookedLicenses' => $totalOverbookedLicenses,
            'complianceRate'          => $complianceRate,
            'underlicensedPools'      => $underlicensedPools,
        ];
    }

    /**
     * Berechnet den Soll-Ist-Quotienten einer einzelnen Lizenz.
     *
     * @return array{
     *     totalQuantity: int,
     *     assignedQuantity: int,
     *     availableQuantity: int,
     *     quotient: float,
     *     status: string
     * }
     */
    public function calculateComplianceQuotient(int $licenseId): array
    {
        $license = $this->licenseRepository->findById($licenseId);
        if ($license === null) {
            throw new NotFoundException("Software-Lizenz mit ID {$licenseId} nicht gefunden.");
        }

        $assigned = $license->assignedCount;
        $total = $license->totalQuantity;
        $available = $license->getAvailableQuantity();
        $quotient = $total > 0 ? round($assigned / $total, 2) : 0.0;

        return [
            'totalQuantity'     => $total,
            'assignedQuantity'  => $assigned,
            'availableQuantity' => $available,
            'quotient'          => $quotient,
            'status'            => $license->getComplianceStatus(),
        ];
    }

    private function validateLicenseData(string $name, string $publisher, int $totalQuantity): void
    {
        $errors = [];

        if (trim($name) === '' || strlen(trim($name)) < 2) {
            $errors['name'] = 'Der Softwarename muss mindestens 2 Zeichen lang sein.';
        }

        if (trim($publisher) === '') {
            $errors['publisher'] = 'Der Hersteller / Publisher ist ein Pflichtfeld.';
        }

        if ($totalQuantity < 0) {
            $errors['total_quantity'] = 'Die Gesamtanzahl der Lizenzen darf nicht negativ sein.';
        }

        if (!empty($errors)) {
            $first = reset($errors);
            throw new ValidationException((string) $first, $errors);
        }
    }

    private function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    private function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
